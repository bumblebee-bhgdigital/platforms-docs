<?php

namespace Platform\Docs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lose Kopplung Dokument ↔ beliebiges Objekt (Morph-Alias + ID), z. B. management_book_meeting #7, mit Rolle. */
class DocumentLink extends Model
{
    protected $table = 'docs_document_links';

    protected $fillable = ['document_id', 'linkable_type', 'linkable_id', 'role', 'created_by'];

    protected $casts = ['linkable_id' => 'integer'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
