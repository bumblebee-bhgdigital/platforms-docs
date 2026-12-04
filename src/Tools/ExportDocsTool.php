<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentExporter;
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
        return 'GET /docs/export - Dokument als Markdown (Titel als H1 vorangestellt, include_title=false lässt ihn weg; Platzhalter als <!-- pending: … -->), PDF (Logo, Fußzeile, Seitenzahlen) oder Word (.docx). PDF/Word kommen Base64-kodiert in content_base64.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'format' => ['type' => 'string', 'enum' => DocumentExporter::FORMATS, 'description' => 'markdown (Default), pdf oder docx.'],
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

            $file = app(DocumentExporter::class)->export($doc, $format, (bool) ($arguments['include_title'] ?? true));
            $result = ['format' => $format, 'version' => $doc->version, 'title' => $doc->title, 'filename' => $file['filename'], 'mime' => $file['mime']];
            $result += $format === 'markdown' ? ['content' => $file['content']] : ['content_base64' => base64_encode($file['content'])];

            return ToolResult::success($result);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Export: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('query', ['export'], true, 'safe', true);
    }
}
