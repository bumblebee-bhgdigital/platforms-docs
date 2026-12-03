<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\MarkdownBlocks;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class ExportDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.export.GET';
    }

    public function getDescription(): string
    {
        return 'GET /docs/export - Dokument als Markdown (Titel als H1 vorangestellt, include_title=false lässt ihn weg; Platzhalter als <!-- pending: … -->). PDF und Word folgen mit #1092.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'format' => ['type' => 'string', 'enum' => ['markdown']],
            'include_title' => ['type' => 'boolean', 'description' => 'Titel als H1 voranstellen (Default true).'],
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
            if (empty($arguments['document_id']) || (($arguments['format'] ?? 'markdown') !== 'markdown')) {
                return $this->validationError('document_id ist Pflicht; format aktuell nur "markdown".', $this->getSchema());
            }
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }

            return ToolResult::success(['format' => 'markdown', 'version' => $doc->version, 'title' => $doc->title, 'content' => MarkdownBlocks::renderDocument($doc->title, $doc->blocks()->get()->map(fn ($b) => ['type' => $b->type, 'content' => $b->content]), (bool) ($arguments['include_title'] ?? true))]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Export: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['export'], true, 'safe', true);
    }
}
