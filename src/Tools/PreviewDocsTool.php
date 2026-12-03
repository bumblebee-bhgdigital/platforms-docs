<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentLinter;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class PreviewDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.preview.GET';
    }

    public function getDescription(): string
    {
        return 'GET /docs/{id}/preview - Prüft ein Dokument nach dem Schreiben: Strukturprobleme je Block (pending = offener Platzhalter, empty_heading, heading_skip, empty_block, table_columns, long_paragraph, no_heading, empty_document), '
            .'Gliederung (outline aus den Überschriften) und Kennzahlen (Blöcke, Wörter, Platzhalter, errors, warnings). Bei Status done sind offene Platzhalter Fehler. Nach jedem Schreiben aufrufen; errors beheben, warnings prüfen. Pflicht: document_id.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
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
            $r = app(DocumentLinter::class)->inspect($doc);
            $s = $r['summary'];

            return ToolResult::success([
                'document_id' => $doc->id, 'version' => $doc->version, 'status' => $doc->status->value,
                'summary' => $s, 'issues' => $r['issues'], 'outline' => $r['outline'],
                'message' => $s['errors'] + $s['warnings'] === 0 ? 'Keine Probleme gefunden.' : "{$s['errors']} Fehler, {$s['warnings']} Warnungen.",
                'team_id' => $team->id,
            ]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler bei der Prüfung: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['preview', 'quality'], true, 'safe', true);
    }
}
