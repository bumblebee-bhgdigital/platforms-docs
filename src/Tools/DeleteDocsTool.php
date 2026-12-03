<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class DeleteDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.DELETE';
    }

    public function getDescription(): string
    {
        return 'DELETE /docs/{id} - Löscht ein Dokument (Soft-Delete, wiederherstellbar über docs.documents.restore.POST). Zum Ablegen ohne Löschen: docs.documents.PUT status=archived.';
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
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }
            $doc->delete();

            return ToolResult::success(['id' => $doc->id, 'uuid' => $doc->uuid, 'message' => "Dokument '{$doc->title}' (#{$doc->id}) gelöscht (Soft-Delete).", 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Löschen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['delete'], false, 'destructive', true);
    }
}
