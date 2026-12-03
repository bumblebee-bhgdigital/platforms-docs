<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\CommentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class UpdateCommentDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.comments.PUT';
    }

    public function getDescription(): string
    {
        return 'PUT /docs/{id}/comments/{comment_id} - Thread als erledigt markieren oder wieder öffnen (resolved=true|false, comment_id = Thread-ID) und/oder den eigenen Kommentartext ändern (body). Pflicht: document_id, comment_id.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'comment_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'comment_id' => ['type' => 'integer'],
            'resolved' => ['type' => 'boolean'],
            'body' => ['type' => 'string'],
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
            if (! array_key_exists('resolved', $arguments) && ! isset($arguments['body'])) {
                return $this->validationError('resolved (bool) und/oder body angeben.', $this->getSchema());
            }
            $svc = app(CommentService::class);
            try {
                if (isset($arguments['body'])) {
                    $c = $svc->edit($c, (string) $arguments['body'], $context->user->id);
                }
                if (array_key_exists('resolved', $arguments)) {
                    $c = $svc->setResolved($c, (bool) $arguments['resolved'], $context->user->id);
                }
            } catch (\InvalidArgumentException $e) {
                return $this->validationError($e->getMessage(), $this->getSchema());
            }

            return ToolResult::success(['comment' => $this->commentToArray($c->load('author:id,name'), $c->isRoot()), 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Ändern des Kommentars: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['comments', 'update', 'resolve'], false, 'write', true);
    }
}
