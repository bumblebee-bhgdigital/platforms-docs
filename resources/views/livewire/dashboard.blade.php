<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Dokumente" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[['label' => 'Dokumente', 'icon' => 'document-text']]">
            <x-slot name="left">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Durchsuchen …"
                       class="h-8 w-56 rounded-[6px] border border-[color:var(--nx-line)] bg-[color:var(--nx-surface)] px-2.5 text-sm placeholder:text-[color:var(--nx-faint)] focus:outline-none focus:ring-2 focus:ring-[color:var(--nx-line-strong)]" />
                <select wire:model.live="statusFilter" class="h-8 rounded-[6px] border border-[color:var(--nx-line)] bg-[color:var(--nx-surface)] px-2 text-sm">
                    <option value="">Alle Status</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
                @if($contexts->isNotEmpty())
                    <select wire:model.live="contextFilter" class="h-8 rounded-[6px] border border-[color:var(--nx-line)] bg-[color:var(--nx-surface)] px-2 text-sm">
                        <option value="">Alle Kontexte</option>
                        @foreach($contexts as $context)
                            <option value="{{ $context }}">{{ $context }}</option>
                        @endforeach
                    </select>
                @endif
            </x-slot>

            <x-nx-button variant="primary" size="sm" wire:click="$set('showCreate', true)">
                @svg('heroicon-o-plus', 'w-4 h-4')
                <span>Neues Dokument</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained" spacing="space-y-6">
        <x-nx-stat-grid :cols="4">
            <x-nx-stat label="Entwürfe" :value="$counts['draft']" icon="heroicon-o-pencil-square" accent="var(--nx-warning)" />
            <x-nx-stat label="Fertig" :value="$counts['done']" icon="heroicon-o-check-circle" accent="var(--nx-success)" />
            <x-nx-stat label="Offene Platzhalter" :value="$counts['pending']" hint="warten auf Angaben" icon="heroicon-o-clock" accent="var(--nx-tone-violet)" />
            <x-nx-stat label="Verknüpft" :value="$counts['linked']" icon="heroicon-o-link" accent="var(--nx-info)" />
        </x-nx-stat-grid>

        <x-nx-section
            :title="$filtered ? 'Gefilterte Dokumente' : 'Zuletzt bearbeitet'"
            :hint="(string) $documents->count()">
            @if($documents->isEmpty())
                <x-nx-card>
                    <x-nx-empty icon="heroicon-o-document-text">
                        {{ $filtered ? 'Keine Dokumente für diese Auswahl.' : 'Noch keine Dokumente im Team.' }}
                        <x-slot name="action">
                            <x-nx-button variant="primary" size="sm" wire:click="$set('showCreate', true)">Erstes Dokument anlegen</x-nx-button>
                        </x-slot>
                    </x-nx-empty>
                </x-nx-card>
            @else
                <x-nx-card flush>
                    <div class="divide-y divide-[color:var(--nx-line)]">
                        @foreach($documents as $document)
                            <x-nx-list-item :href="route('docs.documents.show', $document)"
                                            icon="heroicon-o-document-text"
                                            :title="$document->title"
                                            :subtitle="$previews[$document->id] ?? '—'"
                                            :meta="$document->updated_at->diffForHumans()"
                                            wire:key="doc-{{ $document->id }}">
                                <x-slot name="trailing">
                                    <x-nx-badge :variant="$document->status->badgeVariant()" dot>{{ $document->status->label() }}</x-nx-badge>
                                    @if(! empty($pendingPerDoc[$document->id]))
                                        <x-nx-badge variant="info">{{ $pendingPerDoc[$document->id] }} Platzhalter</x-nx-badge>
                                    @endif
                                </x-slot>
                            </x-nx-list-item>
                        @endforeach
                    </div>
                </x-nx-card>
            @endif
        </x-nx-section>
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
