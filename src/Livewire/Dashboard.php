<?php

namespace Platform\Docs\Livewire;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Platform\Docs\Models\Document;

class Dashboard extends Component
{
    public bool $showCreate = false;

    public string $newTitle = '';

    public function create()
    {
        $this->validate(['newTitle' => 'required|string|max:255']);

        $user = Auth::user();
        $document = Document::create([
            'team_id' => $user->currentTeam->id,
            'title' => $this->newTitle,
            'created_by_user_id' => $user->id,
        ]);

        return redirect()->route('docs.documents.show', $document);
    }

    public function render()
    {
        $documents = Document::where('team_id', Auth::user()->currentTeam->id)
            ->orderByDesc('updated_at')
            ->get();

        return view('docs::livewire.dashboard', [
            'documents' => $documents,
        ])->layout('platform::layouts.app');
    }
}
