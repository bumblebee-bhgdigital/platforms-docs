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
<<<<<<< HEAD
        'geruest' => 'Gerüst zuerst: docs.documents.POST mit title + placeholders=["Ziel: …", …] legt je Abschnitt einen Platzhalter (type=pending, content=Absicht) an. Dann Platzhalter einzeln per docs.documents.batch.POST (op=replace, block_id=<Platzhalter>, blocks=[…]) durch Inhalt ersetzen. Offene Stellen: docs.documents.GET document_id=… only_pending=true.',
        'blocktypen' => 'heading, paragraph, list, code, quote, divider, table, pending sowie Datenblöcke mit JSON-content: chart {kind: bar|line, title?, labels[], series:[{name, values[]}]}, date {date: YYYY-MM-DD, label?}, mention {kind: user|agent, id, label?} (Personen werden benachrichtigt), reference {type: Morph-Alias, id, title?} (Titel live aufgelöst); table ist eine Markdown-Tabelle. Jeder Block hat eine stabile block_id (ULID) und content als Markdown-Text; Markdown dient nur Import/Export.',
=======
        'geruest' => 'Arbeitsweise – Gerüst zuerst: docs.documents.POST mit title + placeholders=["Ziel: …", …] legt je Abschnitt einen Platzhalter (type=pending, content=Absicht) an. Dann Platzhalter einzeln per docs.documents.batch.POST (op=replace, block_id=<Platzhalter>, blocks=[…]) durch Inhalt ersetzen. Offene Stellen: docs.documents.GET document_id=… only_pending=true.',
        'blocktypen' => 'heading, paragraph, list, code, quote, divider, table, pending. Jeder Block hat eine stabile block_id (ULID) und content als Markdown-Text; Markdown dient nur Import/Export.',
>>>>>>> origin/main
        'batch' => 'docs.documents.batch.POST: document_id, if_version (aus docs.documents.GET), operations=[{op: insert|replace|delete|move|update_text, …}]. Alle oder keine. Bei VERSION_CONFLICT enthält die Antwort den aktuellen Stand; neu lesen, Operationen anpassen, wiederholen.',
        'verwalten' => 'Status/Titel: docs.documents.PUT (status=draft|done|archived). Kopieren: docs.documents.duplicate.POST (neue block_ids, Entwurf). Löschen: docs.documents.DELETE (Soft-Delete), zurück mit docs.documents.restore.POST. Prüfen nach dem Schreiben: docs.preview.GET document_id=… liefert issues (pending, empty_heading, heading_skip, empty_block, table_columns, long_paragraph, no_heading), outline und Kennzahlen; errors beheben, warnings prüfen. Bei Status done sind offene Platzhalter Fehler.',
        'versionen' => 'Vor jeder Änderung (Batch, Platzhalter ersetzen, Speichern in der Oberfläche) wird der bisherige Stand als Version gesichert (kind=auto, ausgedünnt auf docs.versions.keep_auto). Vor größeren Umbauten oder beim Versand: docs.versions.POST document_id=… label="An Kunde verschickt" (kind=manual, bleibt dauerhaft). Liste mit Unterschied zum aktuellen Stand (added/removed/changed block_ids): docs.versions.GET; version_id=… liefert den vollständigen Schnappschuss. Zurücksetzen: docs.versions.restore.POST document_id, version_id – block_ids bleiben stabil, der Stand vorher wird als before_restore gesichert (umkehrbar), die Dokument-Version zählt weiter.',
        'kontexte' => 'Dokumente gehören dahin, wo die Arbeit stattfindet: docs.links.POST document_id, linkable_type (Morph-Alias: planner_project, management_book_meeting, management_book_committee, organization_entity …), linkable_id, optional role (protocol|concept|template …). Idempotent. Lösen: docs.links.DELETE. Am Objekt sichtbar: docs.links.GET linkable_type + linkable_id (optional role) oder docs.documents.GET mit denselben Filtern. Beim Anlegen direkt verknüpfen: docs.documents.POST mit linkable_type/linkable_id/role. Dokumente erscheinen zusätzlich als Verknüpfungstyp "Dokumente" (Morph-Alias docs_document) an Organisations-Knoten.',
        'kommentare' => 'Threads am Dokument oder an einem Block (optional mit wörtlich zitierter Textstelle anchor_text). Lesen: docs.comments.GET document_id (state=open|resolved|all, block_id) – jeder Thread mit Antworten, block_id und block_exists. Neu/Antworten: docs.comments.POST (body; block_id/anchor_text für neuen Thread, parent_id für Antwort). Erledigen/Öffnen: docs.comments.PUT resolved=true|false; eigene Kommentare ändern (body) oder löschen (docs.comments.DELETE). Auf eine Bitte im Kommentar reagieren: Thread lesen, den betroffenen Block per docs.documents.batch.POST ändern und dabei comment_id (+ reply, resolve=true) mitgeben – die Antwort im Thread verweist dann auf neue Dokument-Version und geänderte block_ids. Beteiligte (Ersteller, Thread-Autor, Antwortende) werden benachrichtigt; eine Antwort öffnet einen erledigten Thread wieder.',
        'tabs' => 'Ein Dokument hat einen oder mehrere Tabs (z. B. Konzept, Anhang, Protokolle je Sitzung); jeder Block gehört zu genau einem Tab (block.tab_id). Lesen: docs.tabs.GET document_id (oder docs.documents.GET: tabs + tab_id je Block, tab_id=… für einen Tab). Anlegen: docs.tabs.POST (title, optional position); umbenennen/sortieren: docs.tabs.PUT (tab_id, title und/oder position, 1-basiert); löschen: docs.tabs.DELETE (samt Blöcken; der letzte Tab bleibt). Batch: docs.documents.batch.POST mit tab_id – Pflicht bei mehreren Tabs; block_id/after/before müssen im Tab liegen. Jede Tab-Änderung zählt die Dokument-Version hoch und sichert den Vorgängerstand (Versionen enthalten Tabs). Export: docs.documents.export.GET mit tab_id für einen Tab, ohne für alles.',
        'export' => 'docs.documents.export.GET format=markdown (Titel als H1 vorangestellt; include_title=false lässt ihn weg; tab_id für nur einen Tab, sonst alle Tabs mit <!-- tab: Titel -->-Markern). PDF/Word folgen mit #1092.',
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
