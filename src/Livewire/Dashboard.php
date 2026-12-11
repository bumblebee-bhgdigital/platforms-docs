<?php

namespace Platform\Docs\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;
use Platform\Docs\Models\DocumentLink;

class Dashboard extends Component
{
    public bool $showCreate = false;

    public string $newTitle = '';

    public string $search = '';

    /** Statuswert oder leer = alle. */
    public string $statusFilter = '';

    /** Verknüpfungstyp (Morph-Alias) oder leer = alle. */
    public string $contextFilter = '';

    public function create()
    {
        $this->validate(['newTitle' => 'required|string|max:255']);

        $user = Auth::user();
        $document = Document::create([
            'team_id' => $user->currentTeam->id,
            'title' => $this->newTitle,
            'created_by_user_id' => $user->id,
        ]);

        return redirect()->route('docs.documents.show', $document);
    }

    public function render()
    {
        $teamDocs = Document::where('team_id', Auth::user()->currentTeam->id);
        $contexts = DocumentLink::whereIn('document_id', (clone $teamDocs)->select('id'))->distinct()->orderBy('linkable_type')->pluck('linkable_type');

        $query = (clone $teamDocs)->orderByDesc('updated_at');
        if ($this->search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)
                ->orWhereIn('id', Block::where('content', 'like', $like)->select('document_id')));
        }
        if (DocumentStatus::tryFrom($this->statusFilter)) {
            $query->where('status', $this->statusFilter);
        }
        if ($this->contextFilter !== '') {
            $query->whereIn('id', DocumentLink::where('linkable_type', $this->contextFilter)->select('document_id'));
        }
        $documents = $query->get();

        // Vorschau-Zeile: erster Text-Block ohne Überschrift/Platzhalter
        $previews = Block::whereIn('document_id', $documents->pluck('id'))
            ->whereIn('type', [BlockType::PARAGRAPH->value, BlockType::LIST->value, BlockType::QUOTE->value])
            ->orderBy('position')->get()->unique('document_id')
            ->mapWithKeys(fn ($b) => [$b->document_id => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags(Str::markdown((string) $b->content, ['html_input' => 'strip'])))), 140)]);

        // Kennzahlen über das ganze Team (unabhängig vom Filter)
        $allIds = (clone $teamDocs)->pluck('id');
        $statusCounts = (clone $teamDocs)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $pendingPerDoc = Block::whereIn('document_id', $allIds)->where('type', BlockType::PENDING->value)
            ->selectRaw('document_id, count(*) as n')->groupBy('document_id')->pluck('n', 'document_id');
        $linkedCount = DocumentLink::whereIn('document_id', $allIds)->distinct()->count('document_id');

        return view('docs::livewire.dashboard', [
            'documents' => $documents,
            'previews' => $previews,
            'pendingPerDoc' => $pendingPerDoc,
            'contexts' => $contexts,
            'statuses' => DocumentStatus::cases(),
            'filtered' => $this->search !== '' || $this->statusFilter !== '' || $this->contextFilter !== '',
            'counts' => [
                'draft' => (int) ($statusCounts[DocumentStatus::DRAFT->value] ?? 0),
                'done' => (int) ($statusCounts[DocumentStatus::DONE->value] ?? 0),
                'archived' => (int) ($statusCounts[DocumentStatus::ARCHIVED->value] ?? 0),
                'pending' => (int) $pendingPerDoc->sum(),
                'linked' => (int) $linkedCount,
            ],
        ])->layout('platform::layouts.app');
    }
}
