<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\CommentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class CreateCommentDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.comments.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/{id}/comments - Neuer Thread (am Dokument; mit block_id am Block, optional anchor_text = wörtlich im Block vorkommende Textstelle) oder Antwort (parent_id = Thread-ID aus docs.comments.GET). '
            .'Beteiligte (Dokument-Ersteller, Thread-Autor, Antwortende) werden benachrichtigt. Eine Antwort auf einen erledigten Thread öffnet ihn wieder. Pflicht: document_id, body.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'body'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'body' => ['type' => 'string'],
            'block_id' => ['type' => 'string', 'description' => 'Nur bei neuen Threads: Block, an dem der Thread hängt.'],
            'anchor_text' => ['type' => 'string', 'description' => 'Nur bei neuen Threads mit block_id: zitierte Textstelle.'],
            'parent_id' => ['type' => 'integer', 'description' => 'Antwort auf diesen Thread (Wurzelkommentar).'],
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
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }
            try {
                $c = app(CommentService::class)->add($doc, $context->user->id, (string) ($arguments['body'] ?? ''), $arguments['block_id'] ?? null, $arguments['anchor_text'] ?? null, isset($arguments['parent_id']) ? (int) $arguments['parent_id'] : null);
            } catch (\InvalidArgumentException $e) {
                return $this->validationError($e->getMessage(), $this->getSchema());
            }

            return ToolResult::success(['comment' => $this->commentToArray($c->load('author:id,name')), 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Kommentieren: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['comments', 'create'], false, 'write', false);
    }
}
