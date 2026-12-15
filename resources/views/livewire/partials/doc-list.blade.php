{{-- Notizlisten-Spalte (Master): nx-note-item je Dokument.
     Erwartet: $documents (Collection), $previews, $pendingPerDoc (maps), $activeId (?int). --}}
@forelse($documents as $doc)
    <x-nx-note-item
        wire:key="doc-{{ $doc->id }}"
        :href="route('docs.documents.show', $doc)"
        :active="isset($activeId) && $activeId === $doc->id"
        :title="$doc->title"
        :preview="$previews[$doc->id] ?? null"
        :status="$doc->status->value"
        :meta="$doc->status->label().' · '.$doc->updated_at->diffForHumans()">
        @if(! empty($pendingPerDoc[$doc->id]))
            <x-slot name="tags"><x-nx-tag tone="amber">{{ $pendingPerDoc[$doc->id] }} offen</x-nx-tag></x-slot>
        @endif
    </x-nx-note-item>
@empty
    <div class="px-4 py-10 text-center text-sm text-[color:var(--nx-faint)]">
        {{ ($filtered ?? false) ? 'Keine Treffer.' : 'Noch keine Dokumente.' }}
    </div>
@endforelse
