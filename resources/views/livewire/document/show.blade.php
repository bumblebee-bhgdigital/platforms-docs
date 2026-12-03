<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar :title="$document->title" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Dokumente', 'href' => route('docs.dashboard'), 'icon' => 'document-text'],
            ['label' => $document->title],
        ]">
            @if($editing)
                <x-nx-button variant="primary" size="sm" wire:click="save">Speichern</x-nx-button>
            @else
                <x-nx-button variant="secondary" size="sm" wire:click="toggleEdit">Bearbeiten</x-nx-button>
            @endif
            <x-nx-button variant="ghost" size="sm" wire:click="toggleVersions">Versionen</x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained" spacing="space-y-4">
        <div class="flex items-center gap-2">
            @foreach($statuses as $status)
                <x-nx-button size="sm" :variant="$document->status === $status ? 'primary' : 'ghost'"
                             wire:click="setStatus('{{ $status->value }}')">{{ $status->label() }}</x-nx-button>
            @endforeach
        </div>

        @if($links->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm text-[color:var(--nx-muted)]">
                <span>Verknüpft mit:</span>
                @foreach($links as $link)
                    <span class="rounded border border-[color:var(--nx-line)] px-2 py-0.5" wire:key="link-{{ $link->id }}">
                        {{ $link->linkable_type }} #{{ $link->linkable_id }}@if($link->role) · {{ $link->role }}@endif
                    </span>
                @endforeach
            </div>
        @endif

        @if($showVersions)
            <x-nx-card>
                <div class="mb-2 flex items-center gap-2">
                    <input type="text" wire:model="versionLabel" placeholder="Name der Version, z. B. An Kunde verschickt"
                           class="flex-1 rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm" />
                    <x-nx-button variant="secondary" size="sm" wire:click="saveVersion">Version festhalten</x-nx-button>
                </div>
                @forelse($versions as $row)
                    @php $v = $row["model"]; $d = $row["diff"]; @endphp
                    <div class="flex items-center justify-between gap-2 py-1 text-sm" wire:key="version-{{ $v->id }}">
                        <div>
                            <span class="font-medium">{{ $v->label ?: $v->kindLabel() }}</span>
                            <span class="text-[color:var(--nx-muted)]">· {{ $v->created_at->format('d.m.Y H:i') }} · {{ $v->kindLabel() }}</span>
                            <span class="text-[color:var(--nx-muted)]">· +{{ count($d['added']) }} −{{ count($d['removed']) }} ~{{ count($d['changed']) }}</span>
                        </div>
                        <x-nx-button variant="ghost" size="sm" wire:click="restoreVersion({{ $v->id }})"
                                     wire:confirm="Auf diese Version zurücksetzen? Der aktuelle Stand wird vorher gesichert.">Wiederherstellen</x-nx-button>
                    </div>
                @empty
                    <div class="text-sm text-[color:var(--nx-muted)]">Noch keine Versionen.</div>
                @endforelse
            </x-nx-card>
        @endif

        @if($editing)
            <x-nx-input-text name="title" label="Titel" wire:model="title" />
        @endif

        @if($pendingCount > 0)
            <div class="text-sm text-amber-600">{{ $pendingCount }} offene Platzhalter</div>
        @endif

        <x-nx-card>
            @forelse($blocks as $block)
                <div class="py-2" wire:key="block-{{ $block->block_id }}">
                    @if($block->type === \Platform\Docs\Enums\BlockType::PENDING)
                        <div class="rounded border border-dashed border-amber-500 bg-amber-500/5 p-3 text-sm">
                            <div class="mb-1 font-medium text-amber-600">Offen: {{ $block->content }}</div>
                            <textarea wire:model="fills.{{ $block->block_id }}" rows="3" placeholder="Inhalt als Markdown …"
                                      class="w-full rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm"></textarea>
                            <x-nx-button variant="secondary" size="sm" wire:click="fillPending('{{ $block->block_id }}')">Platzhalter ersetzen</x-nx-button>
                        </div>
                    @elseif($editing)
                        <textarea wire:model="contents.{{ $block->block_id }}" rows="3"
                                  class="w-full rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm"></textarea>
                    @else
                        <div class="whitespace-pre-line text-sm">{{ $block->content }}</div>
                    @endif
                </div>
            @empty
                <x-nx-empty icon="heroicon-o-document-text">Dokument ohne Blöcke.</x-nx-empty>
            @endforelse
            <x-nx-button variant="ghost" size="sm" wire:click="addBlock">Block hinzufügen</x-nx-button>
        </x-nx-card>
    </x-ui-page-container>
</x-ui-page>
