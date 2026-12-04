<?php

namespace Platform\Docs\Services;

use Platform\Docs\Models\Comment;
use Platform\Docs\Models\Document;

/**
 * Benachrichtigt Beteiligte über das Notifications-Modul (lose gekoppelt: fehlt es oder schlägt es fehl, bleibt die Aktion gültig).
 */
class DocsNotifier
{
    public const TYPE_COMMENT = 'docs.comment.created';
    public const TYPE_REPLY = 'docs.comment.replied';
    public const TYPE_RESOLVED = 'docs.comment.resolved';
    public const TYPE_MENTION = 'docs.mention.created';

    public static function registerTypes(): void
    {
        if (! class_exists(\Platform\Notifications\NotificationTypeRegistry::class)) {
            return;
        }
        $reg = \Platform\Notifications\NotificationTypeRegistry::class;
        $reg::register(self::TYPE_COMMENT, ['label' => 'Neuer Kommentar im Dokument', 'description' => 'Wenn jemand ein Dokument von dir oder einen Thread, an dem du beteiligt bist, kommentiert', 'group' => 'docs', 'default_channels' => ['database']]);
        $reg::register(self::TYPE_REPLY, ['label' => 'Antwort auf Kommentar', 'description' => 'Wenn jemand in einem Kommentar-Thread antwortet, an dem du beteiligt bist', 'group' => 'docs', 'default_channels' => ['database']]);
        $reg::register(self::TYPE_MENTION, ['label' => 'Erwähnung im Dokument', 'description' => 'Wenn dich jemand in einem Dokument erwähnt', 'group' => 'docs', 'default_channels' => ['database']]);
        $reg::register(self::TYPE_RESOLVED, ['label' => 'Kommentar erledigt', 'description' => 'Wenn ein Kommentar-Thread, an dem du beteiligt bist, als erledigt markiert wird', 'group' => 'docs', 'default_channels' => ['database']]);
    }

    /** @return int[] user ids der Beteiligten eines Threads (Wurzel-Autor, Antwortende) plus Ersteller des Dokuments, ohne $exceptUserId */
    public function participants(Document $doc, ?Comment $root, ?int $exceptUserId): array
    {
        $ids = [$doc->created_by_user_id];
        if ($root) {
            $ids[] = $root->created_by_user_id;
            $ids = array_merge($ids, $root->replies()->pluck('created_by_user_id')->all());
        }

        return array_values(array_unique(array_filter($ids, fn ($i) => $i && (int) $i !== (int) $exceptUserId)));
    }

    /** @param int[] $userIds */
    public function notify(string $type, Document $doc, array $userIds, string $title, string $message, array $extra = []): int
    {
        if ($userIds === [] || ! class_exists(\Platform\Notifications\NotificationDispatcher::class)) {
            return 0;
        }
        try {
            $users = \Platform\Core\Models\User::whereIn('id', $userIds)->get();
            if ($users->isEmpty()) {
                return 0;
            }
            app(\Platform\Notifications\NotificationDispatcher::class)->dispatch($type, [
                'title' => $title,
                'message' => $message,
                'noticable_type' => Document::MORPH_ALIAS,
                'noticable_id' => $doc->id,
                'team_id' => $doc->team_id,
                'metadata' => ['url' => $this->url($doc)] + $extra,
            ], $users);

            return $users->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    private function url(Document $doc): ?string
    {
        try {
            return \Illuminate\Support\Facades\Route::has('docs.documents.show') ? route('docs.documents.show', $doc) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
