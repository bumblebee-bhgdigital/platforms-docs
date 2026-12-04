<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Dokumente" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[['label' => 'Dokumente', 'icon' => 'document-text']]">
            <x-nx-button variant="primary" size="sm" wire:click="$set('showCreate', true)">
                @svg('heroicon-o-plus', 'w-4 h-4')
                <span>Neu</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="full" spacing="space-y-6">
        <div class="flex flex-wrap items-center gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Dokumente durchsuchen …"
                   class="w-64 rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm" />
            <select wire:model.live="statusFilter" class="rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm">
                <option value="">Alle Status</option>
                @foreach($statuses as $status)
                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                @endforeach
            </select>
            @if($contexts->isNotEmpty())
                <select wire:model.live="contextFilter" class="rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm">
                    <option value="">Alle Kontexte</option>
                    @foreach($contexts as $context)
                        <option value="{{ $context }}">{{ $context }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        @if($documents->isEmpty())
            <x-nx-card>
                <x-nx-empty icon="heroicon-o-document-text">{{ $filtered ? 'Keine Dokumente für diese Auswahl.' : 'Noch keine Dokumente im Team.' }}</x-nx-empty>
            </x-nx-card>
        @else
            <x-nx-card flush class="divide-y divide-[color:var(--nx-line)]">
                @foreach($documents as $document)
                    <x-nx-list-item :href="route('docs.documents.show', $document)"
                                    icon="heroicon-o-document-text"
                                    :title="$document->title"
                                    :subtitle="$document->status->label().(! empty($previews[$document->id]) ? ' · '.$previews[$document->id] : '')"
                                    :meta="$document->updated_at->diffForHumans()"
                                    wire:key="doc-{{ $document->id }}" />
                @endforeach
            </x-nx-card>
        @endif
    </x-ui-page-container>

    <x-nx-modal wire:model="showCreate" size="md">
        <x-slot name="header">Dokument anlegen</x-slot>
        <x-nx-input-text name="newTitle" label="Titel" wire:model="newTitle" required />
        <x-slot name="footer">
            <div class="flex justify-end gap-3">
                <x-nx-button variant="ghost" wire:click="$set('showCreate', false)">Abbrechen</x-nx-button>
                <x-nx-button variant="primary" wire:click="create">Anlegen</x-nx-button>
            </div>
        </x-slot>
    </x-nx-modal>
</x-ui-page>
