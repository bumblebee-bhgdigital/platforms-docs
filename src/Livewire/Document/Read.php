<?php

namespace Platform\Docs\Livewire\Document;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;
use Platform\Docs\Services\DocumentReader;

/**
 * Leseansicht: reine Lese-/Freigabe-Perspektive eines Dokuments (ohne Bearbeitung).
 */
class Read extends Component
{
    public Document $document;

    /** Aktiver Tab (tab_id); leer = erster Tab. */
    public ?string $activeTab = null;

    public function mount(Document $document): void
    {
        abort_unless($document->team_id === Auth::user()->currentTeam->id, 404);

        $this->document = $document;
    }

    public function selectTab(string $tabId): void
    {
        $this->activeTab = $this->document->tabs()->where('tab_id', $tabId)->value('tab_id') ?? $this->activeTab;
    }

    public function render()
    {
        $tabs = $this->document->tabs()->get();
        $current = $tabs->firstWhere('tab_id', $this->activeTab) ?? $tabs->first();
        $blocks = $this->document->blocks()->get()->where('tab_id', $current?->tab_id);

        return view('docs::livewire.document.read', [
            'tabs' => $tabs,
            'currentTab' => $current,
            'blocks' => $blocks,
            'toc' => DocumentReader::toc($blocks),
            'links' => $this->document->links()->get(),
            'owner' => $this->document->created_by_user_id ? \Platform\Core\Models\User::find($this->document->created_by_user_id) : null,
            'pendingCount' => Block::where('document_id', $this->document->id)->where('type', BlockType::PENDING->value)->count(),
        ])->layout('platform::layouts.app');
    }
}
