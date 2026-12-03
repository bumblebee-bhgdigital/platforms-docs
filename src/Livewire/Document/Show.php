<?php

namespace Platform\Docs\Livewire\Document;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Models\DocumentVersion;
use Platform\Docs\Services\MarkdownBlocks;
use Platform\Docs\Services\VersionService;

class Show extends Component
{
    public Document $document;

    public bool $editing = false;

    public string $title = '';

    /** @var array<string,string> block_id => Inhalt */
    public array $contents = [];

    public function mount(Document $document)
    {
        abort_unless($document->team_id === Auth::user()->currentTeam->id, 404);

        $this->document = $document;
        $this->title = $document->title;
        $this->contents = $document->blocks->pluck('content', 'block_id')->map(fn ($c) => (string) $c)->all();
    }

    public function toggleEdit(): void
    {
        $this->editing = ! $this->editing;
    }

    public function save(): void
    {
        $this->validate(['title' => 'required|string|max:255']);

        $this->document = app(DocumentService::class)->saveEdits($this->document, $this->title, $this->contents, Auth::id());

        $this->editing = false;
    }

    public function addBlock(): void
    {
        $block = app(DocumentService::class)->appendBlock($this->document, Auth::id());
        $this->document->refresh();
        $this->contents[$block->block_id] = '';
        $this->editing = true;
    }

    /** @var array<string,string> block_id => Markdown als Ersatz für den Platzhalter */
    public array $fills = [];

    public function fillPending(string $blockId): void
    {
        $md = trim($this->fills[$blockId] ?? '');
        if ($md === '') {
            return;
        }
        app(DocumentService::class)->replacePending($this->document, $blockId, MarkdownBlocks::parse($md), Auth::id());
        unset($this->fills[$blockId]);
        $this->document->refresh();
        $this->contents = $this->document->blocks->pluck('content', 'block_id')->map(fn ($c) => (string) $c)->all();
    }

    public bool $showVersions = false;

    public string $versionLabel = '';

    public function toggleVersions(): void
    {
        $this->showVersions = ! $this->showVersions;
    }

    public function saveVersion(): void
    {
        $this->validate(['versionLabel' => 'nullable|string|max:200']);
        app(VersionService::class)->create($this->document, $this->versionLabel ?: null, Auth::id());
        $this->versionLabel = '';
    }

    public function restoreVersion(int $versionId): void
    {
        $version = DocumentVersion::where('document_id', $this->document->id)->findOrFail($versionId);
        app(VersionService::class)->restore($this->document, $version, Auth::id());
        $this->document->refresh();
        $this->title = $this->document->title;
        $this->contents = $this->document->blocks->pluck('content', 'block_id')->map(fn ($c) => (string) $c)->all();
        $this->editing = false;
    }

    public function setStatus(string $status): void
    {
        $this->document->update(['status' => DocumentStatus::from($status)]);
    }

    public function render()
    {
        return view('docs::livewire.document.show', [
            'blocks' => $blocks = $this->document->blocks()->get(),
            'pendingCount' => $blocks->where('type', BlockType::PENDING)->count(),
            'statuses' => DocumentStatus::cases(),
            'links' => $this->document->links()->get(),
            'versions' => $this->showVersions
                ? DocumentVersion::where('document_id', $this->document->id)->orderByDesc('id')->limit(30)->get()
                    ->map(fn ($v) => ['model' => $v, 'diff' => app(VersionService::class)->diffToCurrent($this->document, $v)])
                : collect(),
        ])->layout('platform::layouts.app');
    }
}
