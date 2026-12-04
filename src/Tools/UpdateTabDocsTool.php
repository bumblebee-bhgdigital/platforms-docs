<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class UpdateTabDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.tabs.PUT';
    }

    public function getDescription(): string
    {
        return 'PUT /docs/{id}/tabs/{tab_id} - Tab umbenennen (title) und/oder sortieren (position, 1-basiert). Pflicht: document_id, tab_id. Zählt die Dokument-Version hoch.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'tab_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'tab_id' => ['type' => 'string'],
            'title' => ['type' => 'string'],
            'position' => ['type' => 'integer'],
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
            if (empty($arguments['tab_id']) || (! isset($arguments['title']) && ! isset($arguments['position']))) {
                return $this->validationError('document_id, tab_id und title und/oder position sind Pflicht.', $this->getSchema());
            }
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }
            try {
                $tab = app(DocumentService::class)->updateTab($doc, (string) $arguments['tab_id'], isset($arguments['title']) ? (string) $arguments['title'] : null, isset($arguments['position']) ? (int) $arguments['position'] : null, $context->user->id);
            } catch (\InvalidArgumentException $e) {
                return ToolResult::error('NOT_FOUND', $e->getMessage());
            }
            $doc->refresh();

            return ToolResult::success(['tab' => $this->tabToArray($tab), 'tabs' => $doc->tabs()->get()->map(fn ($t) => $this->tabToArray($t))->all(), 'version' => $doc->version, 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Ändern des Tabs: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['tabs', 'update'], false, 'write', true);
    }
}
