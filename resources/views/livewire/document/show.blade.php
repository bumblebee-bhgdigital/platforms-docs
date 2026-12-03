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
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained" spacing="space-y-4">
        <div class="flex items-center gap-2">
            @foreach($statuses as $status)
                <x-nx-button size="sm" :variant="$document->status === $status ? 'primary' : 'ghost'"
                             wire:click="setStatus('{{ $status->value }}')">{{ $status->label() }}</x-nx-button>
            @endforeach
        </div>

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
