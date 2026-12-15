<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar :title="$document->title" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Dokumente', 'href' => route('docs.dashboard'), 'icon' => 'document-text'],
            ['label' => $document->title],
        ]">
            @unless($editing)
                <x-nx-saved />
            @endunless

            @if($editing)
                <x-nx-button variant="primary" size="sm" wire:click="save">Speichern</x-nx-button>
                <x-nx-button variant="ghost" size="sm" wire:click="toggleEdit">Fertig</x-nx-button>
            @else
                <x-nx-button variant="primary" size="sm" wire:click="toggleEdit">
                    @svg('heroicon-o-pencil-square', 'w-4 h-4') <span>Bearbeiten</span>
                </x-nx-button>
            @endif

            <x-nx-dropdown label="Aktionen" width="w-60">
                <x-nx-dropdown-item wire:click="toggleVersions">@svg('heroicon-o-clock', 'w-4 h-4') Versionen</x-nx-dropdown-item>
                <x-nx-dropdown-item wire:click="toggleComments">@svg('heroicon-o-chat-bubble-left-right', 'w-4 h-4') Kommentare</x-nx-dropdown-item>
                <x-nx-dropdown-item :href="route('docs.documents.read', $document->uuid)">@svg('heroicon-o-book-open', 'w-4 h-4') Leseansicht</x-nx-dropdown-item>

                <x-nx-dropdown-divider />
                @foreach($statuses as $status)
                    <x-nx-dropdown-item wire:click="setStatus('{{ $status->value }}')">
                        @if($document->status === $status)
                            @svg('heroicon-o-check', 'w-4 h-4')
                        @else
                            <span class="w-4"></span>
                        @endif
                        Status: {{ $status->label() }}
                    </x-nx-dropdown-item>
                @endforeach

                <x-nx-dropdown-divider />
                @foreach(['markdown' => 'Markdown', 'pdf' => 'PDF', 'docx' => 'Word'] as $fmt => $label)
                    <x-nx-dropdown-item :href="route('docs.documents.export', ['document' => $document->uuid, 'format' => $fmt])">
                        @svg('heroicon-o-arrow-down-tray', 'w-4 h-4') Export: {{ $label }}
                    </x-nx-dropdown-item>
                @endforeach

                <x-nx-dropdown-divider />
                <x-nx-dropdown-item onclick="window.print()">@svg('heroicon-o-printer', 'w-4 h-4') Drucken</x-nx-dropdown-item>
            </x-nx-dropdown>
        </x-ui-page-actionbar>
    </x-slot>

    {{-- Master: Notizliste --}}
    <x-ui-page-list width="w-[320px]">
        <x-slot name="header">
            <div class="flex items-center justify-between">
                <a href="{{ route('docs.dashboard') }}" wire:navigate class="text-sm font-semibold text-[color:var(--nx-text)] hover:underline">Dokumente</a>
                <button type="button" wire:click="create"
                        class="inline-flex items-center gap-1.5 rounded-[6px] bg-[color:var(--nx-accent)] px-2.5 py-1.5 text-xs font-medium text-[color:var(--nx-on-accent)] transition-colors hover:bg-[color:var(--nx-accent-hover)]">
                    @svg('heroicon-o-plus', 'w-3.5 h-3.5') Neu
                </button>
            </div>
        </x-slot>

        @include('docs::livewire.partials.doc-list', [
            'documents' => $docList,
            'previews' => $listPreviews,
            'pendingPerDoc' => $listPending,
            'activeId' => $document->id,
        ])
    </x-ui-page-list>

    {{-- Detail: Editor --}}
    <x-ui-page-container width="full" spacing="space-y-5">
        <div class="mx-auto max-w-[900px]">
            {{-- Kopf: Badges · Titel · Meta · Verknüpfungen --}}
            <header class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <x-nx-badge :variant="$document->status->badgeVariant()" dot>{{ $document->status->label() }}</x-nx-badge>
                    @if($pendingCount > 0)
                        <x-nx-badge variant="info">{{ $pendingCount }} offene Platzhalter</x-nx-badge>
                    @endif
                </div>
                @if($editing)
                    <x-nx-input-text name="title" wire:model="title" class="max-w-xl" />
                @else
                    <h1 class="font-[var(--nx-font-read)] text-[34px] font-semibold leading-tight tracking-tight text-[color:var(--nx-text)]">{{ $document->title }}</h1>
                @endif
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-[color:var(--nx-faint)]">
                    <span class="tabular-nums">Version {{ $document->version }}</span>
                    <span>· aktualisiert {{ $document->updated_at->diffForHumans() }}</span>
                    <span>· Verantwortlich: {{ $owner?->name ?? 'nicht zugewiesen' }}</span>
                </div>
                @if($links->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs text-[color:var(--nx-faint)]">Verknüpft mit</span>
                        @foreach($links as $link)
                            <x-nx-tag wire:key="link-{{ $link->id }}">{{ class_basename($link->linkable_type) }} #{{ $link->linkable_id }}@if($link->role) · {{ $link->role }}@endif</x-nx-tag>
                        @endforeach
                    </div>
                @endif
            </header>

            {{-- Versionen (umschaltbar) --}}
            @if($showVersions)
                <x-nx-card class="mt-5">
                    <x-nx-section icon="heroicon-o-clock" title="Versionen">
                        <div class="mb-3 flex items-center gap-2">
                            <input type="text" wire:model="versionLabel" placeholder="Name der Version, z. B. An Kunde verschickt"
                                   class="h-8 flex-1 rounded-[6px] border border-[color:var(--nx-line)] bg-transparent px-2.5 text-sm" />
                            <x-nx-button variant="secondary" size="sm" wire:click="saveVersion">Version festhalten</x-nx-button>
                        </div>
                        <div class="divide-y divide-[color:var(--nx-line)]">
                            @forelse($versions as $row)
                                @php $v = $row["model"]; $d = $row["diff"]; @endphp
                                <div class="flex items-center justify-between gap-2 py-2 text-sm" wire:key="version-{{ $v->id }}">
                                    <div class="min-w-0">
                                        <span class="font-medium">{{ $v->label ?: $v->kindLabel() }}</span>
                                        <span class="text-[color:var(--nx-faint)]">· {{ $v->created_at->format('d.m.Y H:i') }} · {{ $v->kindLabel() }}</span>
                                        <span class="text-[color:var(--nx-faint)] tabular-nums">· +{{ count($d['added']) }} −{{ count($d['removed']) }} ~{{ count($d['changed']) }}</span>
                                    </div>
                                    <x-nx-button variant="ghost" size="sm" wire:click="restoreVersion({{ $v->id }})"
                                                 wire:confirm="Auf diese Version zurücksetzen? Der aktuelle Stand wird vorher gesichert.">Wiederherstellen</x-nx-button>
                                </div>
                            @empty
                                <div class="py-2 text-sm text-[color:var(--nx-faint)]">Noch keine Versionen.</div>
                            @endforelse
                        </div>
                    </x-nx-section>
                </x-nx-card>
            @endif

            {{-- Kommentare (umschaltbar) --}}
            @if($showComments)
                <x-nx-card class="mt-5">
                    <x-nx-section icon="heroicon-o-chat-bubble-left-right" title="Kommentare">
                        <div class="mb-3 space-y-2">
                            <div class="text-xs text-[color:var(--nx-faint)]">
                                Neuer Kommentar {{ $commentBlockId ? 'zum markierten Block' : 'zum ganzen Dokument' }}
                                @if($commentBlockId)<button type="button" class="underline" wire:click="commentOn(null)">stattdessen am Dokument</button>@endif
                            </div>
                            <textarea wire:model="newComment" rows="2" placeholder="Kommentar …"
                                      class="w-full rounded-[6px] border border-[color:var(--nx-line)] bg-transparent p-2 text-sm"></textarea>
                            <x-nx-button variant="secondary" size="sm" wire:click="addComment">Kommentieren</x-nx-button>
                        </div>
                        <div class="divide-y divide-[color:var(--nx-line)]">
                            @forelse($threads as $thread)
                                <div class="py-3 text-sm {{ $thread->isResolved() ? 'opacity-60' : '' }}" wire:key="thread-{{ $thread->id }}">
                                    <div class="flex items-center gap-2 text-xs text-[color:var(--nx-faint)]">
                                        <span class="font-medium text-[color:var(--nx-muted)]">{{ $thread->author?->name ?? 'Unbekannt' }}</span>
                                        <span>· {{ $thread->created_at->format('d.m.Y H:i') }}</span>
                                        @if($thread->isResolved())<x-nx-badge variant="success">erledigt</x-nx-badge>@endif
                                    </div>
                                    @if($thread->block_id && $thread->anchor_text)
                                        <div class="my-1 inline-block rounded bg-[rgba(232,89,12,.10)] px-2 py-0.5 text-xs text-[color:var(--nx-warning)]">„{{ \Illuminate\Support\Str::limit($thread->anchor_text, 60) }}"</div>
                                    @endif
                                    <div class="whitespace-pre-line">{{ $thread->body }}</div>
                                    @foreach($thread->replies as $reply)
                                        <div class="mt-2 border-l-2 border-[color:var(--nx-line)] pl-3" wire:key="reply-{{ $reply->id }}">
                                            <div class="text-xs text-[color:var(--nx-faint)]">{{ $reply->author?->name ?? 'Unbekannt' }} · {{ $reply->created_at->format('d.m.Y H:i') }}@if($reply->doc_version) · Version {{ $reply->doc_version }}@endif</div>
                                            <div class="whitespace-pre-line">{{ $reply->body }}</div>
                                        </div>
                                    @endforeach
                                    <div class="mt-2 flex items-center gap-2">
                                        <input type="text" wire:model="replies.{{ $thread->id }}" placeholder="Antworten …"
                                               class="h-8 flex-1 rounded-[6px] border border-[color:var(--nx-line)] bg-transparent px-2.5 text-sm" />
                                        <x-nx-button variant="ghost" size="sm" wire:click="reply({{ $thread->id }})">Antworten</x-nx-button>
                                        @if($thread->isResolved())
                                            <x-nx-button variant="ghost" size="sm" wire:click="resolveThread({{ $thread->id }}, false)">Wieder öffnen</x-nx-button>
                                        @else
                                            <x-nx-button variant="ghost" size="sm" wire:click="resolveThread({{ $thread->id }})">Erledigt</x-nx-button>
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="py-2 text-sm text-[color:var(--nx-faint)]">Noch keine Kommentare.</div>
                            @endforelse
                        </div>
                    </x-nx-section>
                </x-nx-card>
            @endif

            {{-- Offene Platzhalter (Überblick) --}}
            @if($pendingCount > 0)
                <x-nx-callout variant="warning" title="{{ $pendingCount }} offene Platzhalter" class="mt-5">
                    <ul class="mt-1 space-y-0.5">
                        @foreach($pendingBlocks as $p)
                            <li wire:key="pending-{{ $p->block_id }}">
                                <a href="#block-{{ $p->block_id }}" wire:click="selectTab('{{ $p->tab_id }}')" class="underline decoration-[color:var(--nx-line-strong)] underline-offset-2 hover:decoration-current">{{ $p->content }}</a>
                            </li>
                        @endforeach
                    </ul>
                </x-nx-callout>
            @endif

            {{-- Tabs (nur wenn mehr als einer oder im Edit-Modus) --}}
            @if($tabs->count() > 1 || $editing)
                <div class="mt-5 flex flex-wrap items-center gap-1.5 border-b border-[color:var(--nx-line)] pb-2">
                    @foreach($tabs as $tab)
                        <x-nx-button size="sm" :variant="$currentTab->tab_id === $tab->tab_id ? 'secondary' : 'ghost'"
                                     wire:click="selectTab('{{ $tab->tab_id }}')" wire:key="tab-{{ $tab->tab_id }}">{{ $tab->title }}</x-nx-button>
                    @endforeach
                    @if($editing)
                        <div class="ml-1 flex items-center gap-1.5">
                            <input type="text" wire:model="newTabTitle" placeholder="Neuer Tab …"
                                   class="h-8 w-32 rounded-[6px] border border-[color:var(--nx-line)] bg-transparent px-2.5 text-sm" />
                            <x-nx-button variant="ghost" size="sm" wire:click="addTab">+ Tab</x-nx-button>
                            @if($tabs->count() > 1)
                                <x-nx-button variant="ghost" size="sm" wire:click="deleteTab('{{ $currentTab->tab_id }}')"
                                             wire:confirm="Tab samt Blöcken löschen?">Tab löschen</x-nx-button>
                            @endif
                        </div>
                        @error('newTabTitle')<span class="text-xs text-[color:var(--nx-danger)]">{{ $message }}</span>@enderror
                    @endif
                </div>
            @endif

            {{-- Inhalt (TOC + Blöcke) --}}
            <div class="mt-6 flex items-start gap-10">
                @if(count($toc) > 1)
                    <nav class="sticky top-4 hidden max-h-[80vh] w-52 shrink-0 overflow-y-auto text-sm xl:block print:hidden" aria-label="Inhaltsverzeichnis">
                        <div class="mb-2 text-xs font-medium uppercase tracking-wide text-[color:var(--nx-faint)]">Inhalt</div>
                        @foreach($toc as $t)
                            <a href="#block-{{ $t['block_id'] }}" class="block truncate border-l-2 border-[color:var(--nx-line)] py-0.5 pl-3 text-[color:var(--nx-muted)] hover:border-[color:var(--nx-line-strong)] hover:text-[color:var(--nx-text)]"
                               style="padding-left: {{ ($t['level'] - 1) * 0.75 + 0.75 }}rem" wire:key="toc-{{ $t['block_id'] }}">{{ $t['text'] }}</a>
                        @endforeach
                    </nav>
                @endif

                <article class="nx-read min-w-0 max-w-[44rem] flex-1">
                    @forelse($blocks as $block)
                        <div class="group relative" id="block-{{ $block->block_id }}" wire:key="block-{{ $block->block_id }}">
                            @if($block->type === \Platform\Docs\Enums\BlockType::PENDING)
                                <x-nx-placeholder label="Offener Platzhalter" class="my-2">
                                    <div class="text-[color:var(--nx-text)]">{{ $block->content }}</div>
                                    <textarea wire:model="fills.{{ $block->block_id }}" rows="2" placeholder="Inhalt als Markdown …"
                                              class="mt-2 w-full rounded-[6px] border border-[color:var(--nx-line)] bg-[color:var(--nx-surface)] p-2 text-sm" style="font-family:var(--nx-font)"></textarea>
                                    <x-slot name="action">
                                        <x-nx-button variant="secondary" size="sm" wire:click="fillPending('{{ $block->block_id }}')">Einsetzen</x-nx-button>
                                    </x-slot>
                                </x-nx-placeholder>
                            @elseif($editing || $editingBlock === $block->block_id)
                                <div class="my-2 space-y-1">
                                    <textarea wire:model="contents.{{ $block->block_id }}" rows="3"
                                              class="w-full rounded-[6px] border border-[color:var(--nx-line)] bg-transparent p-2 font-mono text-sm" style="font-family:var(--nx-font-mono)"></textarea>
                                    @if(! $editing)
                                        <x-nx-button variant="primary" size="sm" wire:click="saveBlock">Speichern</x-nx-button>
                                        <x-nx-button variant="ghost" size="sm" wire:click="cancelBlock">Abbrechen</x-nx-button>
                                    @endif
                                </div>
                            @else
                                <div class="-mx-2 cursor-text rounded px-2 hover:bg-[color:var(--nx-hover)]" wire:click="editBlock('{{ $block->block_id }}')" title="Klicken zum Bearbeiten">
                                    @if($block->type === \Platform\Docs\Enums\BlockType::CHART)
                                        @php($d = \Platform\Docs\Services\DataBlocks::decode($block->content))
                                        @php($max = max(1, ...array_merge([1], ...array_map(fn ($s) => $s['values'] ?? [], $d['series'] ?? []))))
                                        <div class="my-3 text-sm" style="font-family:var(--nx-font)">
                                            <div class="mb-1 font-medium">{{ $d['title'] ?? '' }} <span class="text-xs text-[color:var(--nx-muted)]">({{ $d['kind'] ?? '' }})</span></div>
                                            @foreach(($d['series'] ?? []) as $s)
                                                @if(($d['kind'] ?? '') === 'line')
                                                    <svg viewBox="0 0 100 30" class="h-16 w-full" preserveAspectRatio="none"><polyline fill="none" stroke="currentColor" stroke-width="1" points="{{ collect($s['values'])->map(fn ($v, $i) => (count($s['values']) > 1 ? $i * 100 / (count($s['values']) - 1) : 50).','.(30 - $v / $max * 28))->implode(' ') }}" /></svg>
                                                    <div class="text-xs text-[color:var(--nx-muted)]">{{ $s['name'] }}: {{ implode(', ', array_map(fn ($l, $v) => $l.' '.$v, $d['labels'], $s['values'])) }}</div>
                                                @else
                                                    @foreach($d['labels'] as $i => $label)
                                                        <div class="flex items-center gap-2"><span class="w-24 truncate">{{ $label }}</span><span class="h-3 bg-current" style="width: {{ max(0, ($s['values'][$i] ?? 0) / $max * 60) }}%"></span><span>{{ $s['values'][$i] ?? '' }}</span></div>
                                                    @endforeach
                                                @endif
                                            @endforeach
                                        </div>
                                    @elseif($block->type->isData())
                                        <p>{{ \Platform\Docs\Services\DataBlocks::toMarkdown($block->type, (string) $block->content) }}</p>
                                    @elseif(trim((string) $block->content) === '' && $block->type !== \Platform\Docs\Enums\BlockType::DIVIDER)
                                        <p class="text-[color:var(--nx-faint)]">Leerer Block – klicken zum Schreiben</p>
                                    @else
                                        {!! \Platform\Docs\Services\DocumentReader::html($block->type, $block->content) !!}
                                    @endif
                                </div>
                            @endif
                            <button type="button" class="absolute -right-1 top-0 translate-x-full text-xs text-[color:var(--nx-muted)] opacity-0 hover:underline group-hover:opacity-100 print:hidden" style="font-family:var(--nx-font)" wire:click="commentOn('{{ $block->block_id }}')">
                                Kommentieren{{ ! empty($commentCounts[$block->block_id]) ? ' ('.$commentCounts[$block->block_id].' offen)' : '' }}
                            </button>
                        </div>
                    @empty
                        <x-nx-empty icon="heroicon-o-document-text">Dokument ohne Blöcke.</x-nx-empty>
                    @endforelse

                    <div class="print:hidden"><x-nx-block-add wire:click="addBlock" /></div>
                </article>
            </div>
        </div>
    </x-ui-page-container>
</x-ui-page>
