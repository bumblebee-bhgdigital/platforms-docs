<?php

namespace Platform\Docs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @ai.description Kommentar an einem Dokument oder Block. Wurzelkommentare bilden Threads (Antworten über parent_id) und können erledigt werden.
 */
class Comment extends Model
{
    use SoftDeletes;

    protected $table = 'docs_comments';

    protected $fillable = [
        'document_id', 'parent_id', 'block_id', 'anchor_text', 'body', 'doc_version', 'refs',
        'resolved_at', 'resolved_by_user_id', 'created_by_user_id',
    ];

    protected $casts = [
        'doc_version' => 'integer',
        'refs' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(\Platform\Core\Models\User::class, 'created_by_user_id');
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }
}
