<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Models\Document;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class ListDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.GET';
    }

    public function getDescription(): string
    {
        return 'GET /docs - Dokumente des Teams. Ohne document_id: Liste (Filter status=draft|done|archived, search, limit/offset). '
            .'Mit document_id (ID oder UUID): ganzes Dokument MIT Block-IDs, Version und Zahl offener Platzhalter; block_ids=[...] liefert nur diese Blöcke. '
            .'Jeder Block nennt seinen tab_id; tab_id=… liefert nur einen Tab. Platzhalter-Liste: only_pending=true.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'document_id' => ['type' => 'string', 'description' => 'ID oder UUID eines Dokuments.'],
            'block_ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Nur diese Blöcke zurückgeben.'],
            'tab_id' => ['type' => 'string', 'description' => 'Nur Blöcke dieses Tabs (tab_id aus docs.tabs.GET / document.tabs).'],
            'only_pending' => ['type' => 'boolean', 'description' => 'Nur offene Platzhalter-Blöcke (type=pending).'],
            'status' => ['type' => 'string', 'description' => 'Filter in der Liste.'],
            'search' => ['type' => 'string', 'description' => 'Suche im Titel.'],
            'linkable_type' => ['type' => 'string', 'description' => 'Filter in der Liste: nur Dokumente, die an dieses Objekt gehängt sind (mit linkable_id, optional role).'],
            'linkable_id' => ['type' => 'integer'], 'role' => ['type' => 'string'],
            'limit' => ['type' => 'integer'], 'offset' => ['type' => 'integer'],
            'team_id' => ['type' => 'integer', 'description' => 'Optional (Default: aktuelles Team).'],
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
                $only = $arguments['block_ids'] ?? null;
                if (! empty($arguments['only_pending'])) {
                    $only = $doc->blocks()->where('type', 'pending')->pluck('block_id')->all() ?: ['-'];
                }

                return ToolResult::success(['document' => $this->documentToArray($doc, true, $only, $arguments['tab_id'] ?? null)]);
            }
            $q = Document::query()->where('team_id', $team->id);
            if (! empty($arguments['status'])) {
                $q->where('status', $arguments['status']);
            }
            if (! empty($arguments['search'])) {
                $q->where('title', 'like', '%'.$arguments['search'].'%');
            }
            if (! empty($arguments['linkable_type']) && ! empty($arguments['linkable_id'])) {
                $q->whereHas('links', fn ($l) => $l->where('linkable_type', $arguments['linkable_type'])->where('linkable_id', (int) $arguments['linkable_id'])
                    ->when(! empty($arguments['role']), fn ($r) => $r->where('role', $arguments['role'])));
            }
            $total = (clone $q)->count();
            $docs = $q->orderByDesc('updated_at')->skip(max((int) ($arguments['offset'] ?? 0), 0))->take(min(max((int) ($arguments['limit'] ?? 50), 1), 200))->get();

            return ToolResult::success(['documents' => $docs->map(fn ($d) => $this->documentToArray($d))->all(), 'total' => $total, 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Laden der Dokumente: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['list', 'read'], true, 'safe', true);
    }
}
