<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class UpdateDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.PUT';
    }

    public function getDescription(): string
    {
        return 'PUT /docs/{id} - Titel und/oder Status eines Dokuments ändern. status = draft (Entwurf) | done (Fertig) | archived (Archiviert). '
            .'Statuswechsel erhöht die Version nicht, eine Titeländerung schon (bei Versionskonflikt-Prüfung berücksichtigen).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'title' => ['type' => 'string'],
            'status' => ['type' => 'string', 'enum' => array_map(fn ($c) => $c->value, DocumentStatus::cases())],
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
            $status = isset($arguments['status']) ? DocumentStatus::tryFrom((string) $arguments['status']) : null;
            $title = isset($arguments['title']) ? trim((string) $arguments['title']) : null;
            if ((isset($arguments['status']) && ! $status) || ($title !== null && $title === '') || ($title === null && ! $status)) {
                return $this->validationError('Mindestens title (nicht leer) oder status (draft|done|archived) angeben.', $this->getSchema());
            }
            if ($status) {
                $doc->status = $status;
            }
            if ($title !== null && $title !== $doc->title) {
                $doc->title = $title;
                $doc->version = $doc->version + 1;
            }
            $doc->save();

            return ToolResult::success(['document' => $this->documentToArray($doc->refresh()), 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Ändern: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['update', 'status'], false, 'write', true);
    }
}
