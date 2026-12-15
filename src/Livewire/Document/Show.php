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
use Platform\Docs\Models\Comment;
use Platform\Docs\Services\CommentService;
use Platform\Docs\Services\DocumentReader;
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

    /** Aktiver Tab (tab_id); leer = erster Tab. */
    public ?string $activeTab = null;

    public string $newTabTitle = '';

    public function selectTab(string $tabId): void
    {
        $this->activeTab = $this->document->tabs()->where('tab_id', $tabId)->value('tab_id') ?? $this->activeTab;
    }

    public function addTab(): void
    {
        $this->validate(['newTabTitle' => 'required|string|max:255']);
        $tab = app(DocumentService::class)->createTab($this->document, $this->newTabTitle, Auth::id());
        $this->document->refresh();
        $this->newTabTitle = '';
        $this->activeTab = $tab->tab_id;
    }

    public function deleteTab(string $tabId): void
    {
        try {
            app(DocumentService::class)->deleteTab($this->document, $tabId, Auth::id());
        } catch (\InvalidArgumentException $e) {
            $this->addError('newTabTitle', $e->getMessage());

            return;
        }
        $this->document->refresh();
        $this->activeTab = null;
        $this->contents = $this->document->blocks->pluck('content', 'block_id')->map(fn ($c) => (string) $c)->all();
    }

    public function toggleEdit(): void
    {
        $this->editing = ! $this->editing;
    }

    /** Neues Dokument aus der Listen-Spalte heraus anlegen. */
    public function create()
    {
        $user = Auth::user();
        $document = Document::create([
            'team_id' => $user->currentTeam->id,
            'title' => 'Unbenannt',
            'created_by_user_id' => $user->id,
        ]);

        return redirect()->route('docs.documents.show', $document);
    }

    public function save(): void
    {
        $this->validate(['title' => 'required|string|max:255']);

        $this->document = app(DocumentService::class)->saveEdits($this->document, $this->title, $this->contents, Auth::id());

        $this->editing = false;
    }

    /** Block, der gerade direkt im Dokument bearbeitet wird (block_id). */
    public ?string $editingBlock = null;

    public function editBlock(string $blockId): void
    {
        if (array_key_exists($blockId, $this->contents)) {
            $this->editingBlock = $blockId;
        }
    }

    public function cancelBlock(): void
    {
        $this->editingBlock = null;
        $this->contents = $this->document->blocks()->pluck('content', 'block_id')->map(fn ($c) => (string) $c)->all();
    }

    public function saveBlock(): void
    {
        if ($this->editingBlock === null) {
            return;
        }
        $this->document = app(DocumentService::class)->saveEdits($this->document, $this->document->title, $this->contents, Auth::id());
        $this->editingBlock = null;
    }

    public function addBlock(): void
    {
        // Wie in render(): ohne (gültigen) aktiven Tab gilt der erste Tab
        $tabs = $this->document->tabs()->get();
        $tabId = ($tabs->firstWhere('tab_id', $this->activeTab) ?? $tabs->first())?->tab_id;
        $block = app(DocumentService::class)->appendBlock($this->document, Auth::id(), tabId: $tabId);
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

    public bool $showComments = false;

    public string $newComment = '';

    /** Block, an dem der nächste neue Thread hängt (leer = ganzes Dokument). */
    public ?string $commentBlockId = null;

    /** @var array<int,string> thread_id => Antworttext */
    public array $replies = [];

    public function toggleComments(): void
    {
        $this->showComments = ! $this->showComments;
    }

    public function commentOn(?string $blockId): void
    {
        $this->commentBlockId = $blockId ?: null;
        $this->showComments = true;
    }

    public function addComment(): void
    {
        $this->validate(['newComment' => 'required|string|max:10000']);
        app(CommentService::class)->add($this->document, Auth::id(), $this->newComment, $this->commentBlockId);
        $this->newComment = '';
        $this->commentBlockId = null;
    }

    public function reply(int $threadId): void
    {
        $text = trim($this->replies[$threadId] ?? '');
        if ($text === '') {
            return;
        }
        app(CommentService::class)->add($this->document, Auth::id(), $text, null, null, $threadId);
        unset($this->replies[$threadId]);
    }

    public function resolveThread(int $threadId, bool $resolved = true): void
    {
        $thread = Comment::where('document_id', $this->document->id)->whereNull('parent_id')->findOrFail($threadId);
        app(CommentService::class)->setResolved($thread, $resolved, Auth::id());
    }

    public function setStatus(string $status): void
    {
        $this->document->update(['status' => DocumentStatus::from($status)]);
    }

    public function render()
    {
        // Listen-Spalte (Master-Detail): Team-Dokumente mit Vorschau + offenen Platzhaltern.
        $docList = Document::where('team_id', Auth::user()->currentTeam->id)
            ->orderByDesc('updated_at')->limit(50)->get();
        $listPreviews = Block::whereIn('document_id', $docList->pluck('id'))
            ->whereIn('type', [BlockType::PARAGRAPH->value, BlockType::LIST->value, BlockType::QUOTE->value])
            ->orderBy('position')->get()->unique('document_id')
            ->mapWithKeys(fn ($b) => [$b->document_id => \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags(\Illuminate\Support\Str::markdown((string) $b->content, ['html_input' => 'strip'])))), 120)]);
        $listPending = Block::whereIn('document_id', $docList->pluck('id'))->where('type', BlockType::PENDING->value)
            ->selectRaw('document_id, count(*) as n')->groupBy('document_id')->pluck('n', 'document_id');

        return view('docs::livewire.document.show', [
            'docList' => $docList,
            'listPreviews' => $listPreviews,
            'listPending' => $listPending,
            'tabs' => $tabs = $this->document->tabs()->get(),
            'currentTab' => $current = $tabs->firstWhere('tab_id', $this->activeTab) ?? $tabs->first(),
            'blocks' => $blocks = $this->document->blocks()->get()->where('tab_id', $current?->tab_id),
            'pendingBlocks' => $pending = app(DocumentService::class)->pendingBlocks($this->document),
            'pendingCount' => $pending->count(),
            'statuses' => DocumentStatus::cases(),
            'threads' => $this->showComments ? app(CommentService::class)->threads($this->document) : collect(),
            'commentCounts' => Comment::where('document_id', $this->document->id)->whereNull('parent_id')->whereNull('resolved_at')->whereNotNull('block_id')->selectRaw('block_id, count(*) as n')->groupBy('block_id')->pluck('n', 'block_id'),
            'links' => $this->document->links()->get(),
            'toc' => DocumentReader::toc($blocks),
            'owner' => $this->document->created_by_user_id ? \Platform\Core\Models\User::find($this->document->created_by_user_id) : null,
            'versions' => $this->showVersions
                ? DocumentVersion::where('document_id', $this->document->id)->orderByDesc('id')->limit(30)->get()
                    ->map(fn ($v) => ['model' => $v, 'diff' => app(VersionService::class)->diffToCurrent($this->document, $v)])
                : collect(),
        ])->layout('platform::layouts.app');
    }
}
