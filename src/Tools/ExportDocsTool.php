<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentExporter;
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
        return 'GET /docs/export - Dokument als Markdown (Titel als H1 vorangestellt, include_title=false lässt ihn weg; tab_id=… exportiert nur diesen Tab, sonst alle Tabs mit <!-- tab: Titel -->-Markern; Platzhalter als <!-- pending: … -->), PDF (Logo, Fußzeile, Seitenzahlen) oder Word (.docx). PDF/Word kommen Base64-kodiert in content_base64 und enthalten immer das ganze Dokument.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'format' => ['type' => 'string', 'enum' => DocumentExporter::FORMATS, 'description' => 'markdown (Default), pdf oder docx.'],
            'tab_id' => ['type' => 'string', 'description' => 'Nur diesen Tab exportieren (nur Markdown; Default: ganzes Dokument).'],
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
            $format = $arguments['format'] ?? 'markdown';
            if (empty($arguments['document_id']) || ! in_array($format, DocumentExporter::FORMATS, true)) {
                return $this->validationError('document_id ist Pflicht; format: markdown, pdf oder docx.', $this->getSchema());
            }
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }

            if ($format !== 'markdown') {
                $file = app(DocumentExporter::class)->export($doc, $format, (bool) ($arguments['include_title'] ?? true));
                $result = ['format' => $format, 'version' => $doc->version, 'title' => $doc->title, 'filename' => $file['filename'], 'mime' => $file['mime']];
                $result += ['content_base64' => base64_encode($file['content'])];

                return ToolResult::success($result);
            }

            $tabs = $doc->tabs()->get();
            if (! empty($arguments['tab_id'])) {
                $tabs = $tabs->where('tab_id', (string) $arguments['tab_id'])->values();
                if ($tabs->isEmpty()) {
                    return ToolResult::error('NOT_FOUND', 'Tab nicht gefunden (docs.tabs.GET).');
                }
            }
            $blocks = $doc->blocks()->get()->groupBy('tab_id');
            $items = [];
            foreach ($tabs as $t) {
                if (empty($arguments['tab_id']) && $tabs->count() > 1) {
                    $items[] = ['tab' => $t->title];
                }
                foreach ($blocks->get($t->tab_id, collect()) as $b) {
                    $items[] = ['type' => $b->type, 'content' => $b->content];
                }
            }

            return ToolResult::success(['format' => 'markdown', 'version' => $doc->version, 'title' => $doc->title, 'tab_id' => $arguments['tab_id'] ?? null, 'content' => MarkdownBlocks::renderDocument($doc->title, $items, (bool) ($arguments['include_title'] ?? true))]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Export: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['export'], true, 'safe', true);
    }
}
