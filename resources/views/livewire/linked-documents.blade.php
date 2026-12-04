<div class="space-y-2">
    <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold text-[color:var(--nx-text)]">Dokumente</h3>
        <x-nx-button variant="ghost" size="sm" wire:click="openLink">Dokument verknüpfen</x-nx-button>
    </div>

    @if($showLink)
        <x-nx-card>
            <div class="mb-2 flex items-center gap-2">
                <input type="text" wire:model.live.debounce.300ms="linkSearch" placeholder="Dokument suchen"
                       class="flex-1 rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm" />
                <input type="text" wire:model="linkRole" placeholder="Rolle, z. B. Protokoll"
                       class="w-48 rounded border border-[color:var(--nx-line)] bg-transparent p-2 text-sm" />
            </div>
            @forelse($candidates as $doc)
                <div class="flex items-center justify-between py-1 text-sm" wire:key="candidate-{{ $doc->id }}">
                    <span>{{ $doc->title }}</span>
                    <x-nx-button variant="secondary" size="sm" wire:click="linkDocument({{ $doc->id }})">Verknüpfen</x-nx-button>
                </div>
            @empty
                <p class="text-sm text-[color:var(--nx-muted)]">Keine Dokumente gefunden.</p>
            @endforelse
        </x-nx-card>
    @endif

    @forelse($links as $link)
        <div class="flex items-center justify-between gap-2 text-sm" wire:key="doc-link-{{ $link->id }}">
            <span>
                @if($hasShowRoute)
                    <a href="{{ route('docs.documents.show', ['document' => $link->document->uuid]) }}" class="hover:underline">{{ $link->document->title }}</a>
                @else
                    {{ $link->document->title }}
                @endif
                @if($link->role)<span class="text-[color:var(--nx-muted)]"> · {{ $link->role }}</span>@endif
            </span>
            <x-nx-button variant="ghost" size="sm" wire:click="unlinkDocument({{ $link->document_id }})">Lösen</x-nx-button>
        </div>
    @empty
        <p class="text-sm text-[color:var(--nx-muted)]">Keine Dokumente verknüpft.</p>
    @endforelse
</div>
