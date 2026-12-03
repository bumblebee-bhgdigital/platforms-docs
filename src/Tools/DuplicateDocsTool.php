<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class DuplicateDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.duplicate.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/{id}/duplicate - Kopiert ein Dokument samt Blöcken (neue block_ids) als neuen Entwurf, z. B. als Vorlage. Pflicht: document_id. Optional: title (Default "<Titel> (Kopie)").';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'title' => ['type' => 'string'],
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
            $copy = app(DocumentService::class)->duplicate($doc, $context->user->id, $arguments['title'] ?? null);

            return ToolResult::success(['document' => $this->documentToArray($copy, true), 'source_id' => $doc->id, 'team_id' => $team->id, 'message' => "Dokument #{$doc->id} kopiert als #{$copy->id}."]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Kopieren: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['duplicate', 'create'], false, 'write', false);
    }
}
