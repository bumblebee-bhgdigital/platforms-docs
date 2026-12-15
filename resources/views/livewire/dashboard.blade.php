<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Dokumente" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[['label' => 'Dokumente', 'icon' => 'document-text']]">
            <x-nx-button variant="primary" size="sm" wire:click="$set('showCreate', true)">
                @svg('heroicon-o-plus', 'w-4 h-4')
                <span>Neues Dokument</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    {{-- Master: Notizliste --}}
    <x-ui-page-list width="w-[340px]">
        <x-slot name="header">
            <div class="mb-2.5 flex items-center justify-between">
                <span class="text-sm font-semibold text-[color:var(--nx-text)]">Alle Dokumente</span>
                <button type="button" wire:click="$set('showCreate', true)"
                        class="inline-flex items-center gap-1.5 rounded-[6px] bg-[color:var(--nx-accent)] px-2.5 py-1.5 text-xs font-medium text-[color:var(--nx-on-accent)] transition-colors hover:bg-[color:var(--nx-accent-hover)]">
                    @svg('heroicon-o-plus', 'w-3.5 h-3.5') Neu
                </button>
            </div>
            <div class="flex items-center gap-2 rounded-[6px] border border-[color:var(--nx-line)] bg-[color:var(--nx-bg)] px-2.5 py-1.5">
                @svg('heroicon-o-magnifying-glass', 'w-4 h-4 text-[color:var(--nx-faint)] shrink-0')
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Durchsuchen …"
                       class="w-full border-0 bg-transparent p-0 text-sm text-[color:var(--nx-text)] placeholder:text-[color:var(--nx-faint)] focus:outline-none focus:ring-0" />
            </div>
            <div class="mt-2 flex items-center gap-1.5">
                <select wire:model.live="statusFilter" class="h-7 flex-1 rounded-[6px] border border-[color:var(--nx-line)] bg-[color:var(--nx-surface)] px-1.5 text-xs text-[color:var(--nx-muted)]">
                    <option value="">Alle Status</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
                @if($contexts->isNotEmpty())
                    <select wire:model.live="contextFilter" class="h-7 flex-1 rounded-[6px] border border-[color:var(--nx-line)] bg-[color:var(--nx-surface)] px-1.5 text-xs text-[color:var(--nx-muted)]">
                        <option value="">Alle Kontexte</option>
                        @foreach($contexts as $context)
                            <option value="{{ $context }}">{{ class_basename($context) }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </x-slot>

        @include('docs::livewire.partials.doc-list', ['activeId' => null])
    </x-ui-page-list>

    {{-- Detail: Willkommens-/Übersichtszustand (kein Dokument gewählt) --}}
    <x-ui-page-container width="full">
        <div class="mx-auto flex h-full max-w-xl flex-col items-center justify-center py-16 text-center">
            <div class="grid h-14 w-14 place-items-center rounded-[14px] bg-[color:var(--nx-accent-soft)]">
                @svg('heroicon-o-document-text', 'w-7 h-7 text-[color:var(--nx-muted)]')
            </div>
            <h2 class="mt-5 text-lg font-semibold text-[color:var(--nx-text)]">Wähle links ein Dokument</h2>
            <p class="mt-1 text-sm text-[color:var(--nx-muted)]">… oder leg ein neues an. Alles, was dein Team schreibt — Angebote, Protokolle, Konzepte — an einem Ort.</p>
            <div class="mt-5">
                <x-nx-button variant="primary" size="sm" wire:click="$set('showCreate', true)">
                    @svg('heroicon-o-plus', 'w-4 h-4') <span>Neues Dokument</span>
                </x-nx-button>
            </div>

            <div class="mt-10 w-full">
                <x-nx-stat-grid :cols="4">
                    <x-nx-stat label="Entwürfe" :value="$counts['draft']" icon="heroicon-o-pencil-square" accent="var(--nx-warning)" />
                    <x-nx-stat label="Fertig" :value="$counts['done']" icon="heroicon-o-check-circle" accent="var(--nx-success)" />
                    <x-nx-stat label="Offene Platzhalter" :value="$counts['pending']" hint="warten auf Angaben" icon="heroicon-o-clock" accent="var(--nx-tone-violet)" />
                    <x-nx-stat label="Verknüpft" :value="$counts['linked']" icon="heroicon-o-link" accent="var(--nx-info)" />
                </x-nx-stat-grid>
            </div>
        </div>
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
