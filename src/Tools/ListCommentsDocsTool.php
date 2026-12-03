<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\CommentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class ListCommentsDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.comments.GET';
    }

    public function getDescription(): string
    {
        return 'GET /docs/{id}/comments - Kommentar-Threads eines Dokuments mit Antworten. Jeder Thread hängt am ganzen Dokument (block_id=null) oder an einem Block (block_id, optional anchor_text = zitierte Textstelle; block_exists=false, wenn der Block inzwischen gelöscht wurde). '
            .'Filter: state=open (Default: alle) | resolved, block_id. Pflicht: document_id. Auf eine Bitte im Kommentar antworten: docs.comments.POST (parent_id); gezielt ändern und den Thread verweisen: docs.documents.batch.POST mit comment_id (+ reply, resolve).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'state' => ['type' => 'string', 'enum' => ['all', 'open', 'resolved']],
            'block_id' => ['type' => 'string'],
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
            $state = $arguments['state'] ?? 'all';
            if (! in_array($state, ['all', 'open', 'resolved'], true)) {
                return $this->validationError('state muss all, open oder resolved sein.', $this->getSchema());
            }
            $threads = app(CommentService::class)->threads($doc, $state === 'all' ? null : $state, $arguments['block_id'] ?? null);

            return ToolResult::success([
                'document_id' => $doc->id,
                'version' => $doc->version,
                'threads' => $threads->map(fn ($c) => $this->commentToArray($c, true))->all(),
                'open' => $threads->filter(fn ($c) => ! $c->isResolved())->count(),
                'team_id' => $team->id,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Laden der Kommentare: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['comments', 'list'], true, 'safe', true);
    }
}
