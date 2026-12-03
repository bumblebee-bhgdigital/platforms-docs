<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class GuideDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    private const TOPICS = [
        'geruest' => 'Gerüst zuerst: docs.documents.POST mit title + placeholders=["Ziel: …", …] legt je Abschnitt einen Platzhalter (type=pending, content=Absicht) an. Dann Platzhalter einzeln per docs.documents.batch.POST (op=replace, block_id=<Platzhalter>, blocks=[…]) durch Inhalt ersetzen. Offene Stellen: docs.documents.GET document_id=… only_pending=true.',
        'blocktypen' => 'heading, paragraph, list, code, quote, divider, table, pending. Jeder Block hat eine stabile block_id (ULID) und content als Markdown-Text; Markdown dient nur Import/Export.',
        'batch' => 'docs.documents.batch.POST: document_id, if_version (aus docs.documents.GET), operations=[{op: insert|replace|delete|move|update_text, …}]. Alle oder keine. Bei VERSION_CONFLICT enthält die Antwort den aktuellen Stand; neu lesen, Operationen anpassen, wiederholen.',
        'kommentare' => 'Noch nicht verfügbar (#1091).',
        'export' => 'docs.documents.export.GET format=markdown. PDF/Word folgen mit #1092.',
    ];

    public function getName(): string
    {
        return 'docs.guide.GET';
    }

    public function getDescription(): string
    {
        return 'GET /docs/guide - Anleitung zur Arbeit mit Dokumenten. topic: '.implode('|', array_keys(self::TOPICS)).' (ohne topic: alle).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['topic' => ['type' => 'string', 'enum' => array_keys(self::TOPICS)]]];
    }

    public function execute(array $arguments, ToolContext $context): ToolResult
    {
        $topic = $arguments['topic'] ?? null;
        if ($topic && ! isset(self::TOPICS[$topic])) {
            return $this->validationError("Unbekanntes Thema '{$topic}'.", $this->getSchema());
        }

        return ToolResult::success(['guide' => $topic ? [$topic => self::TOPICS[$topic]] : self::TOPICS]);
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['guide'], true, 'safe', true);
    }
}
