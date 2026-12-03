<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class CreateLinkDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.links.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/links - Hängt ein Dokument lose an ein Objekt (Morph-Alias + ID), z. B. planner_project, management_book_meeting, management_book_committee, organization_entity. '
            .'Pflicht: document_id, linkable_type, linkable_id. Optional: role (z. B. protocol, concept, template). Idempotent (erneuter Aufruf aktualisiert nur die Rolle). Am Objekt sichtbar über docs.links.GET mit linkable_type + linkable_id.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'linkable_type', 'linkable_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'linkable_type' => ['type' => 'string'],
            'linkable_id' => ['type' => 'integer'],
            'role' => ['type' => 'string'],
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
                $link = app(DocumentService::class)->link($doc, (string) ($arguments['linkable_type'] ?? ''), (int) ($arguments['linkable_id'] ?? 0), $arguments['role'] ?? null, $context->user->id);
            } catch (\InvalidArgumentException $e) {
                return $this->validationError($e->getMessage(), $this->getSchema());
            }

            return ToolResult::success(['link' => $this->linkToArray($link), 'message' => "Dokument #{$doc->id} verknüpft mit {$link->linkable_type} #{$link->linkable_id}.", 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Verknüpfen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['links', 'create'], false, 'write', true);
    }
}
