<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\CommentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class DeleteCommentDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.comments.DELETE';
    }

    public function getDescription(): string
    {
        return 'DELETE /docs/{id}/comments/{comment_id} - Löscht den eigenen Kommentar (Soft-Delete). Ein Thread nimmt seine Antworten mit. Pflicht: document_id, comment_id.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'comment_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'comment_id' => ['type' => 'integer'],
            'team_id' => ['type' => 'integer'],
        ]];
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        try {
            ['team' => $team, 'error' => $error] = $this->resolveTeam($arguments, $context);
            if ($error) {
                return $error;
            }
            $c = $this->findComment($arguments, $team->id);
            if (! $c) {
                return ToolResult::error('NOT_FOUND', 'Kommentar nicht gefunden.');
            }
            try {
                app(CommentService::class)->delete($c, $context->user->id);
            } catch (\InvalidArgumentException $e) {
                return ToolResult::error('ACCESS_DENIED', $e->getMessage());
            }

            return ToolResult::success(['deleted' => true, 'comment_id' => $c->id, 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Löschen des Kommentars: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['comments', 'delete'], false, 'destructive', true);
    }
}
