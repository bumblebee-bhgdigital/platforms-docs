<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class CreateTabDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.tabs.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/{id}/tabs - Neuen (leeren) Tab anlegen, am Ende oder an position (1-basiert). Pflicht: document_id, title. Zählt die Dokument-Version hoch.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'title'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'title' => ['type' => 'string'],
            'position' => ['type' => 'integer', 'description' => 'Optional: Position (1-basiert), sonst am Ende.'],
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
            if (! isset($arguments['title']) || ! is_string($arguments['title'])) {
                return $this->validationError('document_id und title sind Pflicht.', $this->getSchema());
            }
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }
            try {
                $tab = app(DocumentService::class)->createTab($doc, $arguments['title'], $context->user->id, isset($arguments['position']) ? (int) $arguments['position'] : null);
            } catch (\InvalidArgumentException $e) {
                return $this->validationError($e->getMessage(), $this->getSchema());
            }
            $doc->refresh();

            return ToolResult::success(['tab' => $this->tabToArray($tab), 'version' => $doc->version, 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Anlegen des Tabs: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['tabs', 'create'], false, 'write', false);
    }
}
