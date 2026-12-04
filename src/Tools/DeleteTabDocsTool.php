<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class DeleteTabDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.tabs.DELETE';
    }

    public function getDescription(): string
    {
        return 'DELETE /docs/{id}/tabs/{tab_id} - Tab samt seinen Blöcken löschen (der letzte Tab bleibt). Der Vorgängerstand wird als Version gesichert (docs.versions.restore.POST). Pflicht: document_id, tab_id.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'tab_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'tab_id' => ['type' => 'string'],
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
            if (empty($arguments['tab_id'])) {
                return $this->validationError('document_id und tab_id sind Pflicht.', $this->getSchema());
            }
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }
            try {
                app(DocumentService::class)->deleteTab($doc, (string) $arguments['tab_id'], $context->user->id);
            } catch (\InvalidArgumentException $e) {
                return ToolResult::error('VALIDATION_ERROR', $e->getMessage());
            }
            $doc->refresh();

            return ToolResult::success(['deleted' => true, 'tabs' => $doc->tabs()->get()->map(fn ($t) => $this->tabToArray($t))->all(), 'version' => $doc->version, 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Löschen des Tabs: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['tabs', 'delete'], false, 'write', false);
    }
}
