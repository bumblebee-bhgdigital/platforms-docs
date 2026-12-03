<?php

namespace Platform\Docs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Schnappschuss eines Dokuments. snapshot = ['document' => ['title' => …], 'blocks' => [['block_id','type','content','position'], …]].
 */
class DocumentVersion extends Model
{
    public const KIND_AUTO = 'auto';
    public const KIND_MANUAL = 'manual';
    public const KIND_BEFORE_RESTORE = 'before_restore';

    protected $table = 'docs_document_versions';

    protected $fillable = ['document_id', 'revision', 'kind', 'label', 'block_count', 'content_hash', 'snapshot', 'created_by'];

    protected $casts = [
        'revision' => 'integer',
        'block_count' => 'integer',
        'snapshot' => 'array',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(\Platform\Core\Models\User::class, 'created_by');
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            self::KIND_MANUAL => 'Festgehalten',
            self::KIND_BEFORE_RESTORE => 'Vor Wiederherstellung',
            default => 'Automatisch',
        };
    }
}
