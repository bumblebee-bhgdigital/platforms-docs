<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Models\DocumentVersion;
use Platform\Docs\Services\VersionService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class RestoreVersionDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.versions.restore.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/{id}/versions/{version}/restore - Setzt Titel und Blöcke auf eine Version zurück (block_ids bleiben stabil). Der aktuelle Stand wird vorher als Version gesichert (backup_version_id), die Wiederherstellung ist also umkehrbar. Die Dokument-Version zählt weiter (nie zurück). Pflicht: document_id, version_id.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'version_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'version_id' => ['type' => 'integer'],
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
            $v = DocumentVersion::query()->where('document_id', $doc->id)->find((int) ($arguments['version_id'] ?? 0));
            if (! $v) {
                return ToolResult::error('NOT_FOUND', 'Version nicht gefunden (version_id aus docs.versions.GET).');
            }
            $backup = app(VersionService::class)->restore($doc, $v, $context->user->id);
            $doc->refresh();

            return ToolResult::success([
                'document' => $this->documentToArray($doc, true),
                'restored_version_id' => $v->id,
                'backup_version_id' => $backup?->id,
                'message' => "Dokument #{$doc->id} auf Version #{$v->id} zurückgesetzt.".($backup ? " Vorheriger Stand liegt in Version #{$backup->id}." : ''),
                'team_id' => $team->id,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Wiederherstellen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['versions', 'restore'], false, 'write', false);
    }
}
