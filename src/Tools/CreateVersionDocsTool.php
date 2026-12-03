<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\VersionService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class CreateVersionDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.versions.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/{id}/versions - Hält den aktuellen Stand als benannte Version fest (bleibt dauerhaft, wird nicht ausgedünnt), z. B. label "An Kunde verschickt" oder vor einem größeren Umbau. Pflicht: document_id. Optional: label. Bei unverändertem Stand wird die letzte Version benannt statt dupliziert.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'label' => ['type' => 'string'],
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
            $v = app(VersionService::class)->create($doc, $arguments['label'] ?? null, $context->user->id);

            return ToolResult::success(['version' => $this->versionToArray($v), 'message' => "Version #{$v->id} festgehalten ({$v->block_count} Blöcke).", 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Festhalten der Version: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['versions', 'snapshot'], false, 'write', false);
    }
}
