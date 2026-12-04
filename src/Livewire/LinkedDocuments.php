<?php

namespace Platform\Docs\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Platform\Docs\Models\Document;
use Platform\Docs\Models\DocumentLink;
use Platform\Docs\Services\DocumentService;

/**
 * Dokumente, die lose an einem Objekt hängen (Projekt, Gremium, Sitzung, Organisations-Knoten).
 *
 * Einbindung: <livewire:docs.linked-documents linkable-type="management_book_meeting" :linkable-id="$meeting->id" />
 * Verknüpft wird über docs_document_links (linkable_type = Morph-Alias des Objekts), mit Rolle je Verknüpfung.
 */
class LinkedDocuments extends Component
{
    public string $linkableType;

    public int $linkableId;

    public bool $showLink = false;

    public string $linkSearch = '';

    public string $linkRole = '';

    public function mount(string $linkableType, int $linkableId): void
    {
        $this->linkableType = $linkableType;
        $this->linkableId = $linkableId;
    }

    protected function teamId(): int
    {
        return (int) Auth::user()->currentTeam->id;
    }

    public function openLink(): void
    {
        $this->linkSearch = '';
        $this->linkRole = '';
        $this->showLink = true;
    }

    public function linkDocument(int $documentId): void
    {
        $doc = Document::where('team_id', $this->teamId())->findOrFail($documentId);
        app(DocumentService::class)->link($doc, $this->linkableType, $this->linkableId, trim($this->linkRole) ?: null, Auth::id());
        $this->showLink = false;
    }

    public function unlinkDocument(int $documentId): void
    {
        $doc = Document::where('team_id', $this->teamId())->findOrFail($documentId);
        app(DocumentService::class)->unlink($doc, $this->linkableType, $this->linkableId);
    }

    public function render()
    {
        $teamId = $this->teamId();
        $links = DocumentLink::query()
            ->where('linkable_type', $this->linkableType)->where('linkable_id', $this->linkableId)
            ->whereHas('document', fn ($q) => $q->where('team_id', $teamId))
            ->with('document')->get();

        $candidates = collect();
        if ($this->showLink) {
            $candidates = Document::query()->where('team_id', $teamId)
                ->whereNotIn('id', $links->pluck('document_id'))
                ->when(trim($this->linkSearch) !== '', fn ($q) => $q->where('title', 'like', '%'.trim($this->linkSearch).'%'))
                ->orderByDesc('updated_at')->limit(10)->get();
        }

        return view('docs::livewire.linked-documents', [
            'links' => $links,
            'candidates' => $candidates,
            'hasShowRoute' => Route::has('docs.documents.show'),
        ]);
    }
}
