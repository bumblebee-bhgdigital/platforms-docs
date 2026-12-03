<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Models\DocumentVersion;
use Platform\Docs\Services\VersionService;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class ListVersionsDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.versions.GET';
    }

    public function getDescription(): string
    {
        return 'GET /docs/{id}/versions - Versionen eines Dokuments, neueste zuerst, je mit Unterschied zum aktuellen Stand (added/removed/changed block_ids, reordered, title_changed). '
            .'Versionen entstehen automatisch vor jeder Änderung (kind=auto); benannte entstehen über docs.versions.POST (kind=manual, bleiben dauerhaft). '
            .'Pflicht: document_id. Optional: limit (Default 20), version_id (liefert den vollständigen Schnappschuss dieser Version inkl. Blockinhalt).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'limit' => ['type' => 'integer'],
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
            $svc = app(VersionService::class);
            if (! empty($arguments['version_id'])) {
                $v = DocumentVersion::query()->where('document_id', $doc->id)->find((int) $arguments['version_id']);
                if (! $v) {
                    return ToolResult::error('NOT_FOUND', "Version #{$arguments['version_id']} nicht gefunden.");
                }

                return ToolResult::success(['version' => $this->versionToArray($v) + ['diff_to_current' => $svc->diffToCurrent($doc, $v), 'snapshot' => $v->snapshot], 'team_id' => $team->id]);
            }
            $limit = max(1, min(100, (int) ($arguments['limit'] ?? 20)));
            $versions = DocumentVersion::query()->where('document_id', $doc->id)->with('creator:id,name')->orderByDesc('id')->limit($limit)->get();

            return ToolResult::success([
                'document_id' => $doc->id,
                'current_version' => $doc->version,
                'versions' => $versions->map(fn ($v) => $this->versionToArray($v) + ['diff_to_current' => $svc->diffToCurrent($doc, $v)])->all(),
                'hint' => 'Zurücksetzen mit docs.versions.restore.POST {document_id, version_id} – der aktuelle Stand wird vorher gesichert.',
                'team_id' => $team->id,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Laden der Versionen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['versions', 'history'], true, 'safe', true);
    }
}
