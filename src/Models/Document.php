<?php

namespace Platform\Docs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Platform\Docs\Enums\DocumentStatus;
use Symfony\Component\Uid\UuidV7;

/**
 * @ai.description Dokument = geordnete Folge von Blöcken (stabile ID + Typ), team-weit sichtbar, mit Status Entwurf/Fertig/Archiviert.
 *
 * @property-read string $uuid
 */
class Document extends Model
{
    use SoftDeletes;

    public const MORPH_ALIAS = 'docs_document';

    protected $table = 'docs_documents';

    protected $fillable = ['uuid', 'team_id', 'title', 'status', 'version', 'created_by_user_id'];

    protected $casts = [
        'uuid' => 'string',
        'status' => DocumentStatus::class,
        'version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = UuidV7::generate();
            }
            if (empty($model->status)) {
                $model->status = DocumentStatus::DRAFT;
            }
        });
        static::created(function (self $model) {
            Tab::create(['document_id' => $model->id, 'title' => Tab::DEFAULT_TITLE, 'position' => 1]);
        });
    }

    public function links(): HasMany
    {
        return $this->hasMany(DocumentLink::class, 'document_id');
    }

    public function tabs(): HasMany
    {
        return $this->hasMany(Tab::class, 'document_id')->orderBy('position')->orderBy('id');
    }

    /** Alle Blöcke in Dokumentreihenfolge (Positionen laufen dokumentweit über die Tabs). */
    public function blocks(): HasMany
    {
        return $this->hasMany(Block::class, 'document_id')->orderBy('position');
    }
}
