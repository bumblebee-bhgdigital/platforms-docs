<?php

/**
 * Dokumente Web Routes
 * 
 * Diese Datei definiert alle Web-Routes für das Modul.
 * 
 * WICHTIG FÜR LLMs:
 * - Routes werden automatisch mit dem Modul-Prefix versehen (aus Config)
 * - Middleware wird automatisch hinzugefügt (web, auth, etc.)
 * - Route-Namen sollten mit dem Modul-Prefix beginnen
 * 
 * BEISPIEL:
 * Route::get('/', Dashboard::class)->name('docs.dashboard');
 * 
 * Wird zu: /docs/ (wenn prefix = 'docs')
 * 
 * @see Platform\Core\Routing\ModuleRouter für Details
 */

use Platform\Docs\Livewire\Dashboard;
use Platform\Docs\Livewire\Document\Read;
use Platform\Docs\Livewire\Document\Show;
use Platform\Docs\Livewire\Showcase;

/**
 * Dashboard Route
 *
 * Hauptübersicht des Moduls
 */
Route::get('/', Dashboard::class)->name('docs.dashboard');

Route::get('/documents/{document:uuid}', Show::class)->name('docs.documents.show');

Route::get('/documents/{document:uuid}/read', Read::class)->name('docs.documents.read');

Route::get('/documents/{document:uuid}/export/{format}', function (\Platform\Docs\Models\Document $document, string $format) {
    abort_unless($document->team_id === auth()->user()->currentTeam->id, 404);
    abort_unless(in_array($format, \Platform\Docs\Services\DocumentExporter::FORMATS, true), 404);
    $file = app(\Platform\Docs\Services\DocumentExporter::class)->export($document, $format);

    return response($file['content'], 200, [
        'Content-Type' => $file['mime'],
        'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
    ]);
})->name('docs.documents.export');

/**
 * nx-Showcase Route
 *
 * Lebendes Verzeichnis aller x-nx-* Komponenten (Design-Referenz).
 */
Route::get('/showcase', Showcase::class)->name('docs.showcase');

/**
 * Weitere Routes hinzufügen:
 *
 * Route::get('/entities', Entity\Index::class)->name('docs.entities.index');
 * Route::get('/entities/{entity}', Entity\Show::class)->name('docs.entities.show');
 */
