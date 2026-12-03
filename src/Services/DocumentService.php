<?php

namespace Platform\Docs\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;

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
    public function replacePending(Document $doc, string $blockId, array $new): Collection
    {
        if ($new === []) {
            throw new \InvalidArgumentException('Mindestens ein Ersatz-Block erforderlich.');
        }

        return DB::transaction(function () use ($doc, $blockId, $new) {
            $pending = Block::where('document_id', $doc->id)->where('block_id', $blockId)->lockForUpdate()->first();
            if (! $pending || $pending->type !== BlockType::PENDING) {
                throw new \InvalidArgumentException('Block ist kein offener Platzhalter dieses Dokuments.');
            }
            $count = count($new);
            Block::where('document_id', $doc->id)->where('position', '>', $pending->position)->increment('position', $count - 1);

            $pos = $pending->position;
            $created = collect();
            foreach ($new as $b) {
                $type = $b['type'] instanceof BlockType ? $b['type'] : BlockType::from($b['type']);
                $created->push(Block::create([
                    'document_id' => $doc->id,
                    'type' => $type,
                    'content' => (string) $b['content'],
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
    public function applyBatch(Document $doc, int $ifVersion, array $ops): Document
    {
        if ($ops === []) {
            throw new \InvalidArgumentException('Keine Operationen übergeben.');
        }

        return DB::transaction(function () use ($doc, $ifVersion, $ops) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $ifVersion) {
                throw new VersionConflict($locked->version, $locked->blocks()->get()
                    ->map(fn (Block $b) => ['block_id' => $b->block_id, 'type' => $b->type->value, 'content' => $b->content, 'position' => $b->position])
                    ->all());
            }

            /** @var array<int, Block> $list geordnet; neue Blöcke sind unsaved */
            $list = $locked->blocks()->get()->all();
            $removed = [];
            $dirty = [];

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

                return new Block(['document_id' => null, 'type' => $type, 'content' => (string) ($b['content'] ?? '')]);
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
                            $list[$i]->content = (string) ($op['content'] ?? '');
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

            return $locked->refresh();
        });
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
}
