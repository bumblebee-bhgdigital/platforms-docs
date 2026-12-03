<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Models\DocumentLink;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class ListLinksDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.links.GET';
    }

    public function getDescription(): string
    {
        return 'GET /docs/links - Verknüpfungen von Dokumenten mit Objekten. Entweder document_id (woran hängt das Dokument?) oder linkable_type + linkable_id (welche Dokumente hängen an diesem Objekt, z. B. management_book_meeting #7; optional role als Filter). Liefert nur Dokumente des Teams.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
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
            if (! empty($arguments['document_id'])) {
                $doc = $this->findDocument($arguments, $team->id);
                if (! $doc) {
                    return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
                }

                return ToolResult::success(['links' => $doc->links()->get()->map(fn ($l) => $this->linkToArray($l))->all(), 'team_id' => $team->id]);
            }
            if (empty($arguments['linkable_type']) || empty($arguments['linkable_id'])) {
                return $this->validationError('document_id oder linkable_type + linkable_id angeben.', $this->getSchema());
            }
            $links = DocumentLink::query()->where('linkable_type', $arguments['linkable_type'])
                ->where('linkable_id', (int) $arguments['linkable_id'])
                ->when(! empty($arguments['role']), fn ($q) => $q->where('role', $arguments['role']))
                ->whereHas('document', fn ($q) => $q->where('team_id', $team->id))
                ->with('document')->get();

            return ToolResult::success([
                'links' => $links->map(fn ($l) => $this->linkToArray($l) + ['document' => $this->documentToArray($l->document)])->values()->all(),
                'team_id' => $team->id,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Laden der Verknüpfungen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['links', 'list'], true, 'safe', true);
    }
}
