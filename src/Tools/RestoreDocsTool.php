<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class RestoreDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.restore.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/{id}/restore - Stellt ein gelöschtes Dokument (Soft-Delete) wieder her. Pflicht: document_id (ID oder UUID).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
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
            $doc = $this->findDocument($arguments, $team->id, true);
            if (! $doc || ! $doc->trashed()) {
                return ToolResult::error('NOT_FOUND', 'Kein gelöschtes Dokument mit dieser ID.');
            }
            $doc->restore();

            return ToolResult::success(['document' => $this->documentToArray($doc->refresh()), 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Wiederherstellen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['restore'], false, 'write', true);
    }
}
