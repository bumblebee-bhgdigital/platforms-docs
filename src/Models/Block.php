<?php

namespace Platform\Docs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Platform\Docs\Enums\BlockType;
use Symfony\Component\Uid\Ulid;

/**
 * @ai.description Block = Baustein eines Dokuments mit stabiler ID (ULID), Typ, Inhalt und Position.
 */
class Block extends Model
{
    protected $table = 'docs_blocks';

    protected $fillable = ['block_id', 'document_id', 'tab_id', 'type', 'content', 'position'];

    protected $casts = [
        'type' => BlockType::class,
        'position' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->block_id)) {
                $model->block_id = (string) new Ulid();
            }
            // Ohne Angabe landet der Block im ersten Tab des Dokuments
            if (empty($model->tab_id) && $model->document_id) {
                $model->tab_id = Tab::query()->where('document_id', $model->document_id)->orderBy('position')->value('tab_id')
                    ?? Tab::create(['document_id' => $model->document_id, 'title' => Tab::DEFAULT_TITLE, 'position' => 1])->tab_id;
            }
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
