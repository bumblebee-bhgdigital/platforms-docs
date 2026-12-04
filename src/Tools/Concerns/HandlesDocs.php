<?php

namespace Platform\Docs\Tools\Concerns;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;

trait HandlesDocs
{
    protected function resolveTeam(array $arguments, ToolContext $context): array
    {
        if (! $context->user) {
            return ['team' => null, 'error' => ToolResult::error('AUTH_ERROR', 'Kein User im Kontext gefunden.')];
        }
        $teamId = ($arguments['team_id'] ?? null) ?: $context->team?->id;
        if (! $teamId) {
            return ['team' => null, 'error' => ToolResult::error('MISSING_TEAM', 'Kein Team angegeben und kein Team im Kontext. Nutze "core.teams.GET".')];
        }
        $team = $context->user->teams()->where('teams.id', (int) $teamId)->first();
        if (! $team) {
            return ['team' => null, 'error' => ToolResult::error('ACCESS_DENIED', "Kein Zugriff auf Team {$teamId}. Nutze 'core.teams.GET'.")];
        }

        return ['team' => $team, 'error' => null];
    }

    /** Fehler mit erwartetem Schema statt Absturz (vgl. #1075). */
    protected function validationError(string $message, array $schema): ToolResult
    {
        return ToolResult::error('VALIDATION_ERROR', $message.' Erwartetes Schema: '.json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    protected function findDocument(array $arguments, int $teamId, bool $withTrashed = false): ?Document
    {
        $key = $arguments['document_id'] ?? $arguments['id'] ?? null;
        if (! $key) {
            return null;
        }

        return Document::query()->when($withTrashed, fn ($q) => $q->withTrashed())->where('team_id', $teamId)
            ->where(fn ($q) => $q->where('uuid', (string) $key)->orWhere('id', is_numeric($key) ? (int) $key : 0))
            ->first();
    }

    /** Kommentar per comment_id innerhalb eines Dokuments des Teams (document_id Pflicht, damit Team-Zugriff geprüft wird). */
    protected function findComment(array $arguments, int $teamId): ?\Platform\Docs\Models\Comment
    {
        $doc = $this->findDocument($arguments, $teamId);
        if (! $doc || empty($arguments['comment_id'])) {
            return null;
        }

        return \Platform\Docs\Models\Comment::where('document_id', $doc->id)->find((int) $arguments['comment_id']);
    }

    protected function blockToArray(Block $b): array
    {
        return ['block_id' => $b->block_id, 'tab_id' => $b->tab_id, 'type' => $b->type->value, 'content' => $b->content, 'position' => $b->position];
    }

    protected function tabToArray(\Platform\Docs\Models\Tab $t): array
    {
        return ['tab_id' => $t->tab_id, 'title' => $t->title, 'position' => $t->position, 'block_count' => \Platform\Docs\Models\Block::where('document_id', $t->document_id)->where('tab_id', $t->tab_id)->count()];
    }

    protected function documentToArray(Document $d, bool $withBlocks = false, ?array $only = null, ?string $tabId = null): array
    {
        $out = [
            'id' => $d->id,
            'uuid' => $d->uuid,
            'title' => $d->title,
            'status' => $d->status->value,
            'version' => $d->version,
            'team_id' => $d->team_id,
        ];
        if ($withBlocks) {
            $blocks = $d->blocks()->get();
            if ($tabId) {
                $blocks = $blocks->where('tab_id', $tabId);
            }
            if ($only) {
                $blocks = $blocks->whereIn('block_id', $only);
            }
            $out['tabs'] = $d->tabs()->get()->map(fn ($t) => $this->tabToArray($t))->all();
            $out['blocks'] = $blocks->map(fn (Block $b) => $this->blockToArray($b))->values()->all();
            $out['open_placeholders'] = $d->blocks()->where('type', 'pending')->count();
            $out['open_comments'] = \Platform\Docs\Models\Comment::where('document_id', $d->id)->whereNull('parent_id')->whereNull('resolved_at')->count();
            $out['links'] = $d->links()->get()->map(fn ($l) => $this->linkToArray($l))->all();
        }

        return $out;
    }

    protected function linkToArray(\Platform\Docs\Models\DocumentLink $link): array
    {
        return [
            'document_id' => $link->document_id,
            'linkable_type' => $link->linkable_type,
            'linkable_id' => $link->linkable_id,
            'role' => $link->role,
            'created_at' => $link->created_at?->toIso8601String(),
        ];
    }

    protected function commentToArray(\Platform\Docs\Models\Comment $c, bool $withReplies = false): array
    {
        $out = [
            'id' => $c->id,
            'document_id' => $c->document_id,
            'parent_id' => $c->parent_id,
            'block_id' => $c->block_id,
            'block_exists' => $c->block_id ? \Platform\Docs\Models\Block::where('document_id', $c->document_id)->where('block_id', $c->block_id)->exists() : null,
            'anchor_text' => $c->anchor_text,
            'body' => $c->body,
            'author_user_id' => $c->created_by_user_id,
            'author_name' => $c->relationLoaded('author') ? $c->author?->name : null,
            'doc_version' => $c->doc_version,
            'refs' => $c->refs,
            'resolved' => $c->isRoot() ? $c->isResolved() : null,
            'resolved_at' => $c->resolved_at?->toIso8601String(),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
        if ($withReplies) {
            $out['replies'] = $c->replies->map(fn ($r) => $this->commentToArray($r))->all();
        }

        return $out;
    }

    protected function versionToArray(\Platform\Docs\Models\DocumentVersion $v): array
    {
        return [
            'id' => $v->id,
            'revision' => $v->revision,
            'kind' => $v->kind,
            'kind_label' => $v->kindLabel(),
            'label' => $v->label,
            'block_count' => $v->block_count,
            'created_by' => $v->created_by,
            'created_by_name' => $v->relationLoaded('creator') ? $v->creator?->name : null,
            'created_at' => $v->created_at?->toIso8601String(),
        ];
    }

    protected function toolMetadata(string $category, array $tags, bool $readOnly, string $risk, bool $idempotent): array
    {
        return [
            'category' => $category,
            'tags' => array_merge(['docs'], $tags),
            'read_only' => $readOnly,
            'requires_auth' => true,
            'requires_team' => false,
            'risk_level' => $risk,
            'idempotent' => $idempotent,
        ];
    }
}
