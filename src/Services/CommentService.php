<?php

namespace Platform\Docs\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Comment;
use Platform\Docs\Models\Document;

/**
 * Kommentar-Threads: am Dokument (block_id = null) oder an einem Block (optional mit zitierter Textstelle).
 * Antworten hängen an der Wurzel; erledigt wird der ganze Thread. Beteiligte werden benachrichtigt.
 */
class CommentService
{
    public const MAX_BODY = 10000;

    public function __construct(private DocsNotifier $notifier)
    {
    }

    public function add(Document $doc, ?int $userId, string $body, ?string $blockId = null, ?string $anchorText = null, ?int $parentId = null): Comment
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::MAX_BODY) {
            throw new \InvalidArgumentException('body ist Pflicht (max. '.self::MAX_BODY.' Zeichen).');
        }
        $root = null;
        if ($parentId) {
            $root = Comment::where('document_id', $doc->id)->find($parentId);
            if (! $root || ! $root->isRoot()) {
                throw new \InvalidArgumentException('parent_id muss ein Thread (Wurzelkommentar) dieses Dokuments sein.');
            }
            if ($blockId !== null || $anchorText !== null) {
                throw new \InvalidArgumentException('Antworten erben den Anker des Threads – block_id/anchor_text nur bei neuen Threads.');
            }
        }
        if ($blockId !== null && $blockId !== '') {
            $block = Block::where('document_id', $doc->id)->where('block_id', $blockId)->first();
            if (! $block) {
                throw new \InvalidArgumentException("Block {$blockId} gehört nicht zu diesem Dokument.");
            }
            if ($anchorText !== null && $anchorText !== '' && ! str_contains((string) $block->content, $anchorText)) {
                throw new \InvalidArgumentException('anchor_text kommt im Block nicht vor.');
            }
        } else {
            $blockId = null;
            $anchorText = null;
        }

        $comment = Comment::create([
            'document_id' => $doc->id,
            'parent_id' => $root?->id,
            'block_id' => $blockId,
            'anchor_text' => $anchorText !== null && $anchorText !== '' ? mb_substr($anchorText, 0, 500) : null,
            'body' => $body,
            'created_by_user_id' => $userId,
        ]);
        if ($root && $root->isResolved()) {
            // Antwort auf erledigten Thread öffnet ihn wieder
            $root->update(['resolved_at' => null, 'resolved_by_user_id' => null]);
        }
        $this->notifyCreated($doc, $comment, $root, $userId);

        return $comment;
    }

    public function setResolved(Comment $root, bool $resolved, ?int $userId): Comment
    {
        if (! $root->isRoot()) {
            throw new \InvalidArgumentException('Erledigt wird der ganze Thread – comment_id des Wurzelkommentars angeben.');
        }
        $root->update($resolved ? ['resolved_at' => now(), 'resolved_by_user_id' => $userId] : ['resolved_at' => null, 'resolved_by_user_id' => null]);
        if ($resolved) {
            $doc = $root->document;
            $this->notifier->notify(DocsNotifier::TYPE_RESOLVED, $doc, $this->notifier->participants($doc, $root, $userId),
                'Kommentar erledigt', "Ein Kommentar-Thread in „{$doc->title}“ wurde als erledigt markiert.", ['comment_id' => $root->id]);
        }

        return $root->refresh();
    }

    public function edit(Comment $comment, string $body, ?int $userId): Comment
    {
        $this->assertAuthor($comment, $userId);
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > self::MAX_BODY) {
            throw new \InvalidArgumentException('body ist Pflicht (max. '.self::MAX_BODY.' Zeichen).');
        }
        $comment->update(['body' => $body]);

        return $comment;
    }

    /** Eigenen Kommentar löschen (Soft-Delete); ein Wurzelkommentar nimmt seine Antworten mit. */
    public function delete(Comment $comment, ?int $userId): void
    {
        $this->assertAuthor($comment, $userId);
        DB::transaction(function () use ($comment) {
            if ($comment->isRoot()) {
                Comment::where('parent_id', $comment->id)->delete();
            }
            $comment->delete();
        });
    }

    /**
     * Antwort, die eine Änderung im Dokument umsetzt: verweist auf die neue Dokument-Version und die geänderten Blöcke,
     * optional mit Erledigt-Markierung des Threads.
     *
     * @param array<int,string> $changedBlockIds
     */
    public function replyForChange(Document $doc, Comment $root, ?int $userId, ?string $text, bool $resolve, array $changedBlockIds, int $newVersion): Comment
    {
        if (! $root->isRoot() || (int) $root->document_id !== (int) $doc->id) {
            throw new \InvalidArgumentException('comment_id muss ein Thread (Wurzelkommentar) dieses Dokuments sein.');
        }
        $text = trim((string) $text);
        $body = ($text !== '' ? $text."\n\n" : '').'Umgesetzt in Version '.$newVersion.($changedBlockIds ? ' (Blöcke: '.implode(', ', $changedBlockIds).')' : '').'.';
        $reply = $this->add($doc, $userId, $body, null, null, $root->id);
        $reply->update(['doc_version' => $newVersion, 'refs' => ['changed_block_ids' => array_values($changedBlockIds)]]);
        if ($resolve) {
            $this->setResolved($root->refresh(), true, $userId);
        }

        return $reply->refresh();
    }

    /**
     * Threads eines Dokuments mit Antworten.
     *
     * @return Collection<int, Comment> Wurzelkommentare mit geladenen replies
     */
    public function threads(Document $doc, ?string $state = null, ?string $blockId = null): Collection
    {
        return Comment::query()->where('document_id', $doc->id)->whereNull('parent_id')
            ->when($state === 'open', fn ($q) => $q->whereNull('resolved_at'))
            ->when($state === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->when($blockId, fn ($q) => $q->where('block_id', $blockId))
            ->with(['replies.author:id,name', 'author:id,name'])
            ->orderBy('id')->get();
    }

    private function assertAuthor(Comment $comment, ?int $userId): void
    {
        if ($userId === null || (int) $comment->created_by_user_id !== (int) $userId) {
            throw new \InvalidArgumentException('Nur der Autor darf diesen Kommentar ändern oder löschen.');
        }
    }

    private function notifyCreated(Document $doc, Comment $comment, ?Comment $root, ?int $userId): void
    {
        $who = $comment->author?->name ?? 'Jemand';
        $this->notifier->notify(
            $root ? DocsNotifier::TYPE_REPLY : DocsNotifier::TYPE_COMMENT,
            $doc,
            $this->notifier->participants($doc, $root, $userId),
            $root ? 'Antwort im Dokument' : 'Neuer Kommentar im Dokument',
            "{$who} in „{$doc->title}“: ".mb_substr($comment->body, 0, 140),
            ['comment_id' => $root?->id ?? $comment->id, 'block_id' => $root?->block_id ?? $comment->block_id],
        );
    }
}
