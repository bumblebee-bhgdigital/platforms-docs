<?php

namespace Platform\Docs\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;
use Platform\Docs\Models\DocumentVersion;
use Platform\Docs\Models\Tab;

/**
 * Versionen eines Dokuments (Vorbild: Slides VersionService). Vor jeder Änderung sichert checkpoint() den bisherigen Stand;
 * unveränderte Stände werden nie doppelt gespeichert. Benannte (manuelle) Versionen bleiben dauerhaft, automatische werden
 * auf docs.versions.keep_auto ausgedünnt. Wiederherstellen sichert vorher den aktuellen Stand – jede Wiederherstellung ist umkehrbar.
 *
 * docs.versions.session_minutes: 0 (Default) = jede Änderung sichert den Vorgängerstand; >0 = nur zu Beginn einer neuen
 * Änderungsrunde (letzte Änderung länger her) oder wenn die letzte Version älter als docs.versions.auto_minutes ist.
 */
class VersionService
{
    public function checkpoint(Document $doc, ?int $by = null): ?DocumentVersion
    {
        $last = $this->latest($doc);
        $session = (int) config('docs.versions.session_minutes', 0);
        if ($session > 0) {
            $auto = (int) config('docs.versions.auto_minutes', 15);
            $newSession = ! $doc->updated_at || $doc->updated_at->lt(now()->subMinutes($session));
            $stale = ! $last || $last->created_at->lt(now()->subMinutes($auto));
            if (! $newSession && ! $stale) {
                return null;
            }
        }

        return $this->snapshot($doc, DocumentVersion::KIND_AUTO, null, $by, $last);
    }

    /** Stand bewusst festhalten; bei unverändertem Stand wird die letzte Version zur benannten. */
    public function create(Document $doc, ?string $label, ?int $by = null): DocumentVersion
    {
        $label = $label !== null ? (mb_substr(trim($label), 0, 200) ?: null) : null;
        $last = $this->latest($doc);
        $version = $this->snapshot($doc, DocumentVersion::KIND_MANUAL, $label, $by, $last);
        if ($version) {
            return $version;
        }
        $last->update(['kind' => DocumentVersion::KIND_MANUAL, 'label' => $label ?? $last->label]);

        return $last->fresh();
    }

    /** Dokument auf eine Version zurücksetzen. Stabile block_ids bleiben erhalten; Dokument-Version wird weitergezählt. */
    public function restore(Document $doc, DocumentVersion $version, ?int $by = null): ?DocumentVersion
    {
        if ((int) $version->document_id !== (int) $doc->id) {
            throw new \InvalidArgumentException("Version #{$version->id} gehört nicht zu Dokument #{$doc->id}.");
        }
        $snap = $version->snapshot ?? [];

        return DB::transaction(function () use ($doc, $version, $snap, $by) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $last = $this->latest($locked);
            $backup = $this->snapshot($locked, DocumentVersion::KIND_BEFORE_RESTORE, 'Vor Wiederherstellung von Version #'.$version->id, $by, $last) ?? $last;

            // Tabs angleichen (ältere Schnappschüsse ohne Tabs: alles in den ersten Tab)
            $tabRows = Tab::where('document_id', $locked->id)->get()->keyBy('tab_id');
            $firstTab = $tabRows->sortBy('position')->first()?->tab_id;
            $snapTabs = $snap['tabs'] ?? [];
            foreach ($snapTabs as $t) {
                $fields = ['title' => $t['title'], 'position' => (int) $t['position']];
                if ($row = $tabRows->get($t['tab_id'])) {
                    $row->update($fields);
                } else {
                    Tab::create($fields + ['document_id' => $locked->id, 'tab_id' => $t['tab_id']]);
                }
            }
            $snapTabIds = array_column($snapTabs, 'tab_id');
            $fallbackTab = $snapTabIds ? null : $firstTab;

            $current = Block::where('document_id', $locked->id)->get()->keyBy('block_id');
            $keep = [];
            foreach ($snap['blocks'] ?? [] as $b) {
                $tabId = in_array($b['tab_id'] ?? null, $snapTabIds, true) ? $b['tab_id'] : ($fallbackTab ?? $snapTabIds[0] ?? $firstTab);
                $fields = ['tab_id' => $tabId, 'type' => $b['type'], 'content' => $b['content'] ?? '', 'position' => (int) $b['position']];
                if ($row = $current->get($b['block_id'])) {
                    $row->update($fields);
                } else {
                    Block::create($fields + ['document_id' => $locked->id, 'block_id' => $b['block_id']]);
                }
                $keep[] = $b['block_id'];
            }
            foreach ($current as $id => $row) {
                if (! in_array($id, $keep, true)) {
                    $row->delete();
                }
            }
            if ($snapTabs) {
                Tab::where('document_id', $locked->id)->whereNotIn('tab_id', $snapTabIds)->delete();
            }
            $title = $snap['document']['title'] ?? null;
            $locked->update(['title' => $title !== null && $title !== '' ? $title : $locked->title, 'version' => $locked->version + 1]);
            $doc->refresh();

            return $backup;
        });
    }

    /** Unterschied einer Version zum aktuellen Stand, bezogen auf block_id. */
    public function diffToCurrent(Document $doc, DocumentVersion $version): array
    {
        $then = collect($version->snapshot['blocks'] ?? [])->keyBy('block_id');
        $state = $this->state($doc);
        $now = collect($state['blocks'])->keyBy('block_id');
        $changed = $now->filter(fn ($b, $id) => $then->has($id) && $this->blockHash($b) !== $this->blockHash($then[$id]))->keys()->values()->all();

        return [
            'added' => $now->keys()->diff($then->keys())->values()->all(),
            'removed' => $then->keys()->diff($now->keys())->values()->all(),
            'changed' => $changed,
            'reordered' => $then->keys()->intersect($now->keys())->values()->all() !== $now->keys()->intersect($then->keys())->values()->all(),
            'title_changed' => ($version->snapshot['document']['title'] ?? null) !== $state['document']['title'],
        ];
    }

    /** Geänderte block_ids zwischen zwei Zuständen (state()): hinzugekommen, entfernt oder inhaltlich geändert. */
    public function changedBlockIds(array $before, array $after): array
    {
        $a = collect($before['blocks'] ?? [])->keyBy('block_id');
        $b = collect($after['blocks'] ?? [])->keyBy('block_id');
        $changed = $b->filter(fn ($blk, $id) => $a->has($id) && $this->blockHash($blk) !== $this->blockHash($a[$id]))->keys();

        return $b->keys()->diff($a->keys())->merge($a->keys()->diff($b->keys()))->merge($changed)->values()->all();
    }

    public function latest(Document $doc): ?DocumentVersion
    {
        return DocumentVersion::query()->where('document_id', $doc->id)->orderByDesc('id')->first();
    }

    /** Aktueller Stand als Schnappschuss-Array. */
    public function state(Document $doc): array
    {
        return [
            'document' => ['title' => $doc->title],
            'tabs' => Tab::query()->where('document_id', $doc->id)->orderBy('position')->orderBy('id')->get()
                ->map(fn ($t) => ['tab_id' => $t->tab_id, 'title' => $t->title, 'position' => (int) $t->position])->values()->all(),
            'blocks' => Block::query()->where('document_id', $doc->id)->orderBy('position')->orderBy('id')->get()
                ->map(fn ($b) => ['block_id' => $b->block_id, 'type' => $b->type->value, 'content' => (string) $b->content, 'position' => (int) $b->position, 'tab_id' => $b->tab_id])
                ->values()->all(),
        ];
    }

    private function snapshot(Document $doc, string $kind, ?string $label, ?int $by, ?DocumentVersion $last): ?DocumentVersion
    {
        $state = $this->state($doc);
        // Ein leeres, neues Dokument braucht keine automatische Version
        if ($kind === DocumentVersion::KIND_AUTO && $state['blocks'] === [] && ! $last) {
            return null;
        }
        $hash = sha1(json_encode($state));
        if ($last && $last->content_hash === $hash) {
            return null;
        }

        $version = DocumentVersion::create([
            'document_id' => $doc->id,
            'revision' => (int) $doc->version,
            'kind' => $kind,
            'label' => $label,
            'block_count' => count($state['blocks']),
            'content_hash' => $hash,
            'snapshot' => $state,
            'created_by' => $by ?? Auth::id(),
        ]);
        $this->prune($doc);

        return $version;
    }

    /** Nur nicht festgehaltene Versionen ausdünnen. */
    private function prune(Document $doc): void
    {
        $keep = max(5, (int) config('docs.versions.keep_auto', 100));
        $ids = DocumentVersion::query()->where('document_id', $doc->id)->where('kind', '!=', DocumentVersion::KIND_MANUAL)
            ->orderByDesc('id')->skip($keep)->take(1000)->pluck('id');
        if ($ids->isNotEmpty()) {
            DocumentVersion::query()->whereIn('id', $ids)->delete();
        }
    }

    private function blockHash(array $b): string
    {
        return md5(($b['type'] ?? '')."\0".($b['content'] ?? ''));
    }
}
