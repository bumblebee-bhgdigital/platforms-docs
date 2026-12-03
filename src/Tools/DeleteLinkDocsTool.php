<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class DeleteLinkDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.links.DELETE';
    }

    public function getDescription(): string
    {
        return 'DELETE /docs/links - Löst die Verknüpfung eines Dokuments mit einem Objekt. Pflicht: document_id, linkable_type, linkable_id. Das Dokument selbst bleibt bestehen.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'linkable_type', 'linkable_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'linkable_type' => ['type' => 'string'],
            'linkable_id' => ['type' => 'integer'],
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
            if (empty($arguments['linkable_type']) || empty($arguments['linkable_id'])) {
                return $this->validationError('document_id, linkable_type und linkable_id sind Pflicht.', $this->getSchema());
            }
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }
            $ok = app(DocumentService::class)->unlink($doc, (string) $arguments['linkable_type'], (int) $arguments['linkable_id']);

            return ToolResult::success(['deleted' => $ok, 'message' => $ok ? 'Verknüpfung gelöst.' : 'Keine solche Verknüpfung.', 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Lösen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['links', 'delete'], false, 'destructive', true);
    }
}
