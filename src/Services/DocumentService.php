<?php

namespace Platform\Docs\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;
use Platform\Docs\Models\DocumentLink;
use Platform\Docs\Models\Tab;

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
                    'tab_id' => $pending->tab_id,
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
     * Blöcke gehören zu einem Tab: $tabId nennt ihn (Block-IDs und Ziele müssen darin liegen); ohne Angabe nur bei Dokumenten mit einem einzigen Tab.
     *
     * @param array<int, array<string, mixed>> $ops
     * @throws VersionConflict wenn $ifVersion nicht der aktuellen Version entspricht
     * @throws \InvalidArgumentException bei ungültiger Operation (Batch wird komplett zurückgerollt)
     */
    public function applyBatch(Document $doc, int $ifVersion, array $ops, ?int $userId = null, ?string $tabId = null): Document
    {
        if ($ops === []) {
            throw new \InvalidArgumentException('Keine Operationen übergeben.');
        }

        return DB::transaction(function () use ($doc, $ifVersion, $ops, $userId, $tabId) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $ifVersion) {
                throw new VersionConflict($locked->version, $locked->blocks()->get()
                    ->map(fn (Block $b) => ['block_id' => $b->block_id, 'type' => $b->type->value, 'content' => $b->content, 'position' => $b->position, 'tab_id' => $b->tab_id])
                    ->all());
            }

            $tabs = $locked->tabs()->get();
            if ($tabId === null || $tabId === '') {
                if ($tabs->count() > 1) {
                    throw new \InvalidArgumentException('Das Dokument hat mehrere Tabs: tab_id angeben ('.$tabs->map(fn (Tab $t) => $t->tab_id.' = '.$t->title)->implode(', ').').');
                }
                $tab = $tabs->first();
            } else {
                $tab = $tabs->firstWhere('tab_id', $tabId);
                if (! $tab) {
                    throw new \InvalidArgumentException("Tab {$tabId} nicht gefunden.");
                }
            }

            app(VersionService::class)->checkpoint($locked, $userId);

            /** @var array<int, Block> $list geordnet; neue Blöcke sind unsaved */
            $all = $locked->blocks()->get();
            $list = $all->where('tab_id', $tab->tab_id)->values()->all();
            $removed = [];
            $dirty = [];
            $before = collect($list)->pluck('block_id')->all();

            $indexOf = function (string $id) use (&$list, $tab): int {
                foreach ($list as $i => $b) {
                    if ($b->block_id === $id) {
                        return $i;
                    }
                }
                throw new \InvalidArgumentException("Block {$id} nicht gefunden (Tab {$tab->tab_id}).");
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
            $pos = 0;
            foreach ($tabs as $t) {
                $inTab = $t->is($tab) ? $list : $all->where('tab_id', $t->tab_id)->values()->all();
                foreach ($inTab as $b) {
                    $b->document_id = $locked->id;
                    $b->tab_id = $t->tab_id;
                    $b->position = ++$pos;
                    $b->save();
                }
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
            $copy->tabs()->delete();
            $tabMap = [];
            foreach ($doc->tabs()->get() as $t) {
                $tabMap[$t->tab_id] = Tab::create(['document_id' => $copy->id, 'title' => $t->title, 'position' => $t->position])->tab_id;
            }
            foreach ($doc->blocks()->get() as $b) {
                Block::create([
                    'document_id' => $copy->id,
                    'tab_id' => $tabMap[$b->tab_id] ?? null,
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

    /** Leeren Absatz am Ende eines Tabs anhängen (Oberfläche); ohne Tab: letzter Tab. */
    public function appendBlock(Document $doc, ?int $userId = null, BlockType $type = BlockType::PARAGRAPH, string $content = '', ?string $tabId = null): Block
    {
        return DB::transaction(function () use ($doc, $userId, $type, $content, $tabId) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $tabs = $locked->tabs()->get();
            $tab = $tabId ? $tabs->firstWhere('tab_id', $tabId) : $tabs->last();
            if (! $tab) {
                throw new \InvalidArgumentException('Tab nicht gefunden.');
            }
            app(VersionService::class)->checkpoint($locked, $userId);
            // Hinter den letzten Block des Tabs (bzw. der davor liegenden Tabs) einfügen, Folgende rücken nach
            $before = $tabs->takeWhile(fn (Tab $t) => ! $t->is($tab))->push($tab)->pluck('tab_id');
            $after = (int) Block::where('document_id', $locked->id)->whereIn('tab_id', $before)->max('position');
            Block::where('document_id', $locked->id)->where('position', '>', $after)->increment('position');
            $block = Block::create([
                'document_id' => $locked->id,
                'tab_id' => $tab->tab_id,
                'type' => $type,
<<<<<<< HEAD
                'content' => DataBlocks::normalize($type, $content),
                'position' => ((int) $locked->blocks()->max('position')) + 1,
=======
                'content' => $content,
                'position' => $after + 1,
>>>>>>> origin/main
            ]);
            $locked->update(['version' => $locked->version + 1]);

            return $block;
        });
    }

    /** Neuen Tab (am Ende, oder an Position $position, 1-basiert) anlegen. */
    public function createTab(Document $doc, string $title, ?int $userId = null, ?int $position = null): Tab
    {
        $title = $this->tabTitle($title);

        return DB::transaction(function () use ($doc, $title, $userId, $position) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            app(VersionService::class)->checkpoint($locked, $userId);
            $tab = Tab::create(['document_id' => $locked->id, 'title' => $title, 'position' => 1 + (int) Tab::where('document_id', $locked->id)->max('position')]);
            $this->commitTabs($locked, $position !== null ? $this->moved($locked, $tab->tab_id, $position) : null);

            return $tab->refresh();
        });
    }

    /** Tab umbenennen und/oder an Position $position (1-basiert) verschieben. */
    public function updateTab(Document $doc, string $tabId, ?string $title, ?int $position, ?int $userId = null): Tab
    {
        $title = $title !== null ? $this->tabTitle($title) : null;

        return DB::transaction(function () use ($doc, $tabId, $title, $position, $userId) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $tab = Tab::where('document_id', $locked->id)->where('tab_id', $tabId)->first();
            if (! $tab) {
                throw new \InvalidArgumentException("Tab {$tabId} nicht gefunden.");
            }
            app(VersionService::class)->checkpoint($locked, $userId);
            if ($title !== null) {
                $tab->update(['title' => $title]);
            }
            $this->commitTabs($locked, $position !== null ? $this->moved($locked, $tabId, $position) : null);

            return $tab->refresh();
        });
    }

    /** Tab samt Blöcken löschen; der letzte Tab bleibt immer bestehen. */
    public function deleteTab(Document $doc, string $tabId, ?int $userId = null): void
    {
        DB::transaction(function () use ($doc, $tabId, $userId) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $tab = Tab::where('document_id', $locked->id)->where('tab_id', $tabId)->first();
            if (! $tab) {
                throw new \InvalidArgumentException("Tab {$tabId} nicht gefunden.");
            }
            if (Tab::where('document_id', $locked->id)->count() <= 1) {
                throw new \InvalidArgumentException('Der letzte Tab kann nicht gelöscht werden.');
            }
            app(VersionService::class)->checkpoint($locked, $userId);
            Block::where('document_id', $locked->id)->where('tab_id', $tabId)->delete();
            $tab->delete();
            $this->commitTabs($locked);
        });
    }

    private function tabTitle(string $title): string
    {
        $title = mb_substr(trim(str_replace(["\r", "\n"], ' ', $title)), 0, 255);
        if ($title === '') {
            throw new \InvalidArgumentException('Tab-Titel darf nicht leer sein.');
        }

        return $title;
    }

    /** @return array<int, string> tab_ids in neuer Reihenfolge, $tabId an Position $position (1-basiert) */
    private function moved(Document $doc, string $tabId, int $position): array
    {
        $ids = Tab::where('document_id', $doc->id)->orderBy('position')->orderBy('id')->pluck('tab_id')->reject(fn ($id) => $id === $tabId)->values()->all();
        array_splice($ids, max(0, min($position - 1, count($ids))), 0, [$tabId]);

        return $ids;
    }

    /** Tab-Positionen (optional in neuer Reihenfolge) und dokumentweite Block-Positionen neu vergeben, Version erhöhen. */
    private function commitTabs(Document $locked, ?array $order = null): void
    {
        $tabs = $locked->tabs()->get();
        if ($order !== null) {
            $tabs = $tabs->sortBy(fn (Tab $t) => array_search($t->tab_id, $order, true))->values();
        }
        $blocks = Block::where('document_id', $locked->id)->orderBy('position')->orderBy('id')->get()->groupBy('tab_id');
        $pos = 0;
        foreach ($tabs as $i => $t) {
            if ((int) $t->position !== $i + 1) {
                $t->update(['position' => $i + 1]);
            }
            foreach ($blocks->get($t->tab_id, collect()) as $b) {
                if ((int) $b->position !== ++$pos) {
                    $b->update(['position' => $pos]);
                }
            }
        }
        $locked->update(['version' => $locked->version + 1]);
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
