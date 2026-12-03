<?php

namespace Platform\Docs\Livewire\Document;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Services\MarkdownBlocks;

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

        $this->document->update(['title' => $this->title, 'version' => $this->document->version + 1]);

        foreach ($this->document->blocks as $block) {
            if (array_key_exists($block->block_id, $this->contents)) {
                $block->update(['content' => $this->contents[$block->block_id]]);
            }
        }

        $this->editing = false;
    }

    public function addBlock(): void
    {
        $block = Block::create([
            'document_id' => $this->document->id,
            'type' => BlockType::PARAGRAPH,
            'content' => '',
            'position' => ((int) $this->document->blocks()->max('position')) + 1,
        ]);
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
        app(DocumentService::class)->replacePending($this->document, $blockId, MarkdownBlocks::parse($md));
        unset($this->fills[$blockId]);
        $this->document->refresh();
        $this->contents = $this->document->blocks->pluck('content', 'block_id')->map(fn ($c) => (string) $c)->all();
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
        ])->layout('platform::layouts.app');
    }
}
