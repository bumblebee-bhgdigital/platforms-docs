<?php

namespace Platform\Docs\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;
use Platform\Docs\Models\DocumentLink;

/**
 * Dokument-Operationen, die UI und MCP gemeinsam nutzen.
 */
class DocumentService
{
    /**
     * Gerüst anlegen: Titel + je Abschnitt ein Platzhalter-Block mit Absicht.
     *
     * @param array<int, string> $intents
     */
    public function createScaffold(int $teamId, ?int $userId, string $title, array $intents): Document
    {
        return DB::transaction(function () use ($teamId, $userId, $title, $intents) {
            $doc = Document::create(['team_id' => $teamId, 'title' => $title, 'created_by_user_id' => $userId]);
            $pos = 0;
            foreach ($intents as $intent) {
                Block::create([
                    'document_id' => $doc->id,
                    'type' => BlockType::PENDING,
                    'content' => (string) $intent,
                    'position' => ++$pos,
                ]);
            }

            return $doc->refresh();
        });
    }

    /** @return Collection<int, Block> */
    public function pendingBlocks(Document $doc): Collection
    {
        return $doc->blocks()->where('type', BlockType::PENDING->value)->get();
    }

    /**
     * Platzhalter durch einen oder mehrere Blöcke ersetzen (ein Schritt, atomar).
     * Der erste neue Block übernimmt die Position des Platzhalters, nachfolgende Blöcke rücken nach.
     *
     * @param array<int, array{type: BlockType|string, content: string}> $new
     * @return Collection<int, Block> die neu angelegten Blöcke
     */
    public function replacePending(Document $doc, string $blockId, array $new, ?int $userId = null): Collection
    {
        if ($new === []) {
            throw new \InvalidArgumentException('Mindestens ein Ersatz-Block erforderlich.');
        }

        return DB::transaction(function () use ($doc, $blockId, $new, $userId) {
            $pending = Block::where('document_id', $doc->id)->where('block_id', $blockId)->lockForUpdate()->first();
            if (! $pending || $pending->type !== BlockType::PENDING) {
                throw new \InvalidArgumentException('Block ist kein offener Platzhalter dieses Dokuments.');
            }
            app(VersionService::class)->checkpoint($doc, $userId);
            $count = count($new);
            Block::where('document_id', $doc->id)->where('position', '>', $pending->position)->increment('position', $count - 1);

            $pos = $pending->position;
            $created = collect();
            foreach ($new as $b) {
                $type = $b['type'] instanceof BlockType ? $b['type'] : BlockType::from($b['type']);
                $created->push(Block::create([
                    'document_id' => $doc->id,
                    'type' => $type,
                    'content' => DataBlocks::normalize($type, (string) $b['content']),
                    'position' => $pos++,
                ]));
            }
            $pending->delete();
            $doc->update(['version' => $doc->version + 1]);

            return $created;
        });
    }

    /**
     * Mehrere Operationen atomar ausführen (alle oder keine), mit Versionsprüfung.
     * Operationen: insert (after|before|sonst Ende), replace (blocks), delete, move (after|before), update_text.
     * Geordnete Folge wird im Speicher umgebaut und am Ende einmal persistiert.
     *
     * @param array<int, array<string, mixed>> $ops
     * @throws VersionConflict wenn $ifVersion nicht der aktuellen Version entspricht
     * @throws \InvalidArgumentException bei ungültiger Operation (Batch wird komplett zurückgerollt)
     */
    public function applyBatch(Document $doc, int $ifVersion, array $ops, ?int $userId = null): Document
    {
        if ($ops === []) {
            throw new \InvalidArgumentException('Keine Operationen übergeben.');
        }

        return DB::transaction(function () use ($doc, $ifVersion, $ops, $userId) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $ifVersion) {
                throw new VersionConflict($locked->version, $locked->blocks()->get()
                    ->map(fn (Block $b) => ['block_id' => $b->block_id, 'type' => $b->type->value, 'content' => $b->content, 'position' => $b->position])
                    ->all());
            }

            app(VersionService::class)->checkpoint($locked, $userId);

            /** @var array<int, Block> $list geordnet; neue Blöcke sind unsaved */
            $list = $locked->blocks()->get()->all();
            $removed = [];
            $dirty = [];
            $before = collect($list)->pluck('block_id')->all();

            $indexOf = function (string $id) use (&$list): int {
                foreach ($list as $i => $b) {
                    if ($b->block_id === $id) {
                        return $i;
                    }
                }
                throw new \InvalidArgumentException("Block {$id} nicht gefunden.");
            };
            $target = function (array $op) use (&$list, $indexOf): int {
                if (! empty($op['after'])) {
                    return $indexOf($op['after']) + 1;
                }
                if (! empty($op['before'])) {
                    return $indexOf($op['before']);
                }

                return count($list);
            };
            $make = function (array $b): Block {
                $type = ($b['type'] ?? 'paragraph') instanceof BlockType ? $b['type'] : BlockType::from($b['type'] ?? 'paragraph');

                return new Block(['document_id' => null, 'type' => $type, 'content' => DataBlocks::normalize($type, (string) ($b['content'] ?? ''))]);
            };

            foreach ($ops as $n => $op) {
                $kind = $op['op'] ?? null;
                try {
                    switch ($kind) {
                        case 'insert':
                            $blk = $make($op);
                            array_splice($list, $target($op), 0, [$blk]);
                            break;
                        case 'replace':
                            $i = $indexOf((string) ($op['block_id'] ?? ''));
                            $new = array_map($make, $op['blocks'] ?? [$op]);
                            if ($new === []) {
                                throw new \InvalidArgumentException('replace braucht mindestens einen Block.');
                            }
                            $removed[] = $list[$i];
                            array_splice($list, $i, 1, $new);
                            break;
                        case 'delete':
                            $i = $indexOf((string) ($op['block_id'] ?? ''));
                            $removed[] = $list[$i];
                            array_splice($list, $i, 1);
                            break;
                        case 'move':
                            $i = $indexOf((string) ($op['block_id'] ?? ''));
                            $blk = $list[$i];
                            array_splice($list, $i, 1);
                            array_splice($list, $target($op), 0, [$blk]);
                            break;
                        case 'update_text':
                            $i = $indexOf((string) ($op['block_id'] ?? ''));
                            $list[$i]->content = DataBlocks::normalize($list[$i]->type, (string) ($op['content'] ?? ''));
                            break;
                        default:
                            throw new \InvalidArgumentException('Unbekannte Operation.');
                    }
                } catch (\InvalidArgumentException $e) {
                    throw new \InvalidArgumentException('Operation #'.($n + 1).' ('.($kind ?? '?').'): '.$e->getMessage(), 0, $e);
                }
            }

            foreach ($removed as $b) {
                if ($b->exists) {
                    $b->delete();
                }
            }
            foreach ($list as $pos => $b) {
                $b->document_id = $locked->id;
                $b->position = $pos + 1;
                $b->save();
            }
            $locked->update(['version' => $locked->version + 1]);
            $this->notifyMentions($locked, array_filter($list, fn (Block $b) => $b->type === BlockType::MENTION && ! in_array($b->block_id, $before, true)), $userId);

            return $locked->refresh();
        });
    }

    /** Neue @Personen-Erwähnungen benachrichtigen (Agenten haben keinen Posteingang). */
    private function notifyMentions(Document $doc, array $blocks, ?int $userId): void
    {
        $ids = [];
        foreach ($blocks as $b) {
            $d = DataBlocks::decode($b->content);
            if (($d['kind'] ?? null) === 'user') {
                $ids[] = (int) $d['id'];
            }
        }
        $ids = array_values(array_diff(array_unique($ids), [(int) $userId]));
        if ($ids !== []) {
            app(DocsNotifier::class)->notify(DocsNotifier::TYPE_MENTION, $doc, $ids, 'Du wurdest in einem Dokument erwähnt', 'Dokument „'.$doc->title.'“');
        }
    }

    /** Dokument samt Blöcken kopieren (neue Block-IDs, Entwurf, Version 1). */
    public function duplicate(Document $doc, ?int $userId, ?string $title = null): Document
    {
        return DB::transaction(function () use ($doc, $userId, $title) {
            $copy = Document::create([
                'team_id' => $doc->team_id,
                'title' => $title !== null && trim($title) !== '' ? trim($title) : $doc->title.' (Kopie)',
                'status' => DocumentStatus::DRAFT,
                'created_by_user_id' => $userId,
            ]);
            foreach ($doc->blocks()->get() as $b) {
                Block::create([
                    'document_id' => $copy->id,
                    'type' => $b->type,
                    'content' => $b->content,
                    'position' => $b->position,
                ]);
            }

            return $copy->refresh();
        });
    }

    /**
     * Bearbeitung aus der Oberfläche speichern: Titel und geänderte Block-Inhalte in einer Transaktion,
     * Vorgängerstand wird als Version gesichert, Dokument-Version steigt (nur bei echter Änderung).
     *
     * @param array<string,string> $contents block_id => Inhalt
     */
    public function saveEdits(Document $doc, string $title, array $contents, ?int $userId = null): Document
    {
        return DB::transaction(function () use ($doc, $title, $contents, $userId) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $blocks = $locked->blocks()->get();
            $changed = $blocks->filter(fn (Block $b) => array_key_exists($b->block_id, $contents) && (string) $b->content !== (string) $contents[$b->block_id]);
            if ($changed->isEmpty() && $title === $locked->title) {
                return $locked;
            }
            app(VersionService::class)->checkpoint($locked, $userId);
            foreach ($changed as $b) {
                $b->update(['content' => (string) $contents[$b->block_id]]);
            }
            $locked->update(['title' => $title, 'version' => $locked->version + 1]);

            return $locked->refresh();
        });
    }

    /** Leeren Absatz am Ende anhängen (Oberfläche). */
    public function appendBlock(Document $doc, ?int $userId = null, BlockType $type = BlockType::PARAGRAPH, string $content = ''): Block
    {
        return DB::transaction(function () use ($doc, $userId, $type, $content) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            app(VersionService::class)->checkpoint($locked, $userId);
            $block = Block::create([
                'document_id' => $locked->id,
                'type' => $type,
                'content' => DataBlocks::normalize($type, $content),
                'position' => ((int) $locked->blocks()->max('position')) + 1,
            ]);
            $locked->update(['version' => $locked->version + 1]);

            return $block;
        });
    }

    /** Dokument lose an ein Objekt hängen (Morph-Alias + ID), idempotent; Rolle optional. */
    public function link(Document $doc, string $linkableType, int $linkableId, ?string $role, ?int $userId): DocumentLink
    {
        $linkableType = trim($linkableType);
        if (! preg_match('/^[a-z0-9_.\\\\-]{2,100}$/i', $linkableType) || $linkableId <= 0) {
            throw new \InvalidArgumentException('linkable_type (Morph-Alias, z. B. planner_project) und linkable_id (> 0) sind erforderlich.');
        }
        $link = DocumentLink::firstOrNew(['document_id' => $doc->id, 'linkable_type' => $linkableType, 'linkable_id' => $linkableId]);
        $link->role = $role !== null ? (mb_substr(trim($role), 0, 50) ?: null) : $link->role;
        $link->created_by ??= $userId;
        $link->save();

        return $link;
    }

    public function unlink(Document $doc, string $linkableType, int $linkableId): bool
    {
        return DocumentLink::query()->where('document_id', $doc->id)
            ->where('linkable_type', $linkableType)->where('linkable_id', $linkableId)->delete() > 0;
    }
}
