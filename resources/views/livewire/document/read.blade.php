<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar :title="$document->title" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Dokumente', 'href' => route('docs.dashboard'), 'icon' => 'document-text'],
            ['label' => $document->title],
        ]">
            @if($tabs->count() > 1)
                <x-slot name="left">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach($tabs as $tab)
                            <x-nx-button size="sm" :variant="$currentTab->tab_id === $tab->tab_id ? 'secondary' : 'ghost'"
                                         wire:click="selectTab('{{ $tab->tab_id }}')" wire:key="rtab-{{ $tab->tab_id }}">{{ $tab->title }}</x-nx-button>
                        @endforeach
                    </div>
                </x-slot>
            @endif

            <x-nx-button variant="primary" size="sm" :href="route('docs.documents.show', $document)">
                @svg('heroicon-o-pencil-square', 'w-4 h-4') <span>Bearbeiten</span>
            </x-nx-button>
            <x-nx-dropdown label="Export">
                @foreach(['markdown' => 'Markdown', 'pdf' => 'PDF', 'docx' => 'Word'] as $fmt => $label)
                    <x-nx-dropdown-item :href="route('docs.documents.export', ['document' => $document->uuid, 'format' => $fmt])">
                        @svg('heroicon-o-arrow-down-tray', 'w-4 h-4') {{ $label }}
                    </x-nx-dropdown-item>
                @endforeach
                <x-nx-dropdown-divider />
                <x-nx-dropdown-item onclick="window.print()">@svg('heroicon-o-printer', 'w-4 h-4') Drucken</x-nx-dropdown-item>
            </x-nx-dropdown>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="full" spacing="space-y-0">
        <div class="mx-auto flex w-full max-w-5xl items-start justify-center gap-12 px-1 py-2">
            {{-- Inhaltsverzeichnis --}}
            @if(count($toc) > 1)
                <nav class="sticky top-4 hidden w-52 shrink-0 max-h-[80vh] overflow-y-auto text-sm xl:block print:hidden" aria-label="Inhaltsverzeichnis">
                    <div class="mb-2 text-xs font-medium uppercase tracking-wide text-[color:var(--nx-faint)]">Inhalt</div>
                    @foreach($toc as $t)
                        <a href="#block-{{ $t['block_id'] }}" class="block truncate border-l-2 border-[color:var(--nx-line)] py-1 pl-3 text-[color:var(--nx-muted)] hover:border-[color:var(--nx-line-strong)] hover:text-[color:var(--nx-text)]"
                           style="padding-left: {{ ($t['level'] - 1) * 0.75 + 0.75 }}rem" wire:key="rtoc-{{ $t['block_id'] }}">{{ $t['text'] }}</a>
                    @endforeach
                </nav>
            @endif

            {{-- Lesespalte --}}
            <article class="min-w-0 max-w-[44rem] flex-1">
                <header class="mb-6">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <x-nx-badge :variant="$document->status->badgeVariant()" dot>{{ $document->status->label() }}</x-nx-badge>
                        @if($pendingCount > 0)
                            <x-nx-badge variant="info">{{ $pendingCount }} offene Platzhalter</x-nx-badge>
                        @endif
                    </div>
                    <h1 class="font-[var(--nx-font-read)] text-[36px] font-semibold leading-tight tracking-tight text-[color:var(--nx-text)]" style="text-wrap:balance">{{ $document->title }}</h1>
                    <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-[color:var(--nx-faint)]">
                        <span class="tabular-nums">Version {{ $document->version }}</span>
                        <span>· aktualisiert {{ $document->updated_at->diffForHumans() }}</span>
                        @if($owner)<span>· {{ $owner->name }}</span>@endif
                        @foreach($links as $link)
                            <x-nx-badge wire:key="rlink-{{ $link->id }}">{{ $link->linkable_type }} #{{ $link->linkable_id }}</x-nx-badge>
                        @endforeach
                    </div>
                </header>

                <div class="nx-read">
                    @forelse($blocks as $block)
                        <div id="block-{{ $block->block_id }}" wire:key="rblock-{{ $block->block_id }}">
                            @if($block->type === \Platform\Docs\Enums\BlockType::PENDING)
                                <x-nx-placeholder label="Platzhalter" tone="violet" class="my-4">
                                    {{ $block->content }} — wird noch ergänzt.
                                </x-nx-placeholder>
                            @elseif($block->type === \Platform\Docs\Enums\BlockType::CHART)
                                @php($d = \Platform\Docs\Services\DataBlocks::decode($block->content))
                                @php($max = max(1, ...array_merge([1], ...array_map(fn ($s) => $s['values'] ?? [], $d['series'] ?? []))))
                                <div class="my-4 text-sm">
                                    <div class="mb-1 font-medium">{{ $d['title'] ?? '' }} <span class="text-xs text-[color:var(--nx-faint)]">({{ $d['kind'] ?? '' }})</span></div>
                                    @foreach(($d['series'] ?? []) as $s)
                                        @if(($d['kind'] ?? '') === 'line')
                                            <svg viewBox="0 0 100 30" class="h-16 w-full" preserveAspectRatio="none"><polyline fill="none" stroke="currentColor" stroke-width="1" points="{{ collect($s['values'])->map(fn ($v, $i) => (count($s['values']) > 1 ? $i * 100 / (count($s['values']) - 1) : 50).','.(30 - $v / $max * 28))->implode(' ') }}" /></svg>
                                            <div class="text-xs text-[color:var(--nx-faint)]">{{ $s['name'] }}: {{ implode(', ', array_map(fn ($l, $v) => $l.' '.$v, $d['labels'], $s['values'])) }}</div>
                                        @else
                                            @foreach($d['labels'] as $i => $label)
                                                <div class="flex items-center gap-2"><span class="w-24 truncate">{{ $label }}</span><span class="h-3 bg-current" style="width: {{ max(0, ($s['values'][$i] ?? 0) / $max * 60) }}%"></span><span>{{ $s['values'][$i] ?? '' }}</span></div>
                                            @endforeach
                                        @endif
                                    @endforeach
                                </div>
                            @elseif($block->type->isData())
                                <p>{{ \Platform\Docs\Services\DataBlocks::toMarkdown($block->type, (string) $block->content) }}</p>
                            @elseif(trim((string) $block->content) !== '' || $block->type === \Platform\Docs\Enums\BlockType::DIVIDER)
                                {!! \Platform\Docs\Services\DocumentReader::html($block->type, $block->content) !!}
                            @endif
                        </div>
                    @empty
                        <x-nx-empty icon="heroicon-o-document-text">Dieses Dokument ist noch leer.</x-nx-empty>
                    @endforelse

                    <footer class="mt-10 flex flex-wrap items-center gap-x-2 gap-y-1 border-t border-[color:var(--nx-line)] pt-4 text-xs text-[color:var(--nx-faint)]">
                        <span class="tabular-nums">Version {{ $document->version }}</span>
                        <span>· {{ $document->status->label() }}</span>
                        @if($owner)<span>· gepflegt von {{ $owner->name }}</span>@endif
                    </footer>
                </div>
            </article>
        </div>
    </x-ui-page-container>
</x-ui-page>
