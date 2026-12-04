<?php

namespace Platform\Docs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Symfony\Component\Uid\Ulid;

/**
 * @ai.description Tab = Seite eines Dokuments mit stabiler ID (ULID), Titel und Position; gruppiert die Blöcke.
 */
class Tab extends Model
{
    public const DEFAULT_TITLE = 'Tab 1';

    protected $table = 'docs_tabs';

    protected $fillable = ['tab_id', 'document_id', 'title', 'position'];

    protected $casts = ['position' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->tab_id)) {
                $model->tab_id = (string) new Ulid();
            }
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class, 'document_id', 'document_id')->where('docs_blocks.tab_id', $this->tab_id)->orderBy('position');
    }
}
