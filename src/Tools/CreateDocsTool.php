<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Services\MarkdownBlocks;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class CreateDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs - Dokument anlegen. Gerüst zuerst: title + placeholders=["Ziel: …","Ergebnisse: …"] legt je Abschnitt einen Platzhalter-Block (type=pending, content=Absicht) an. '
            .'Alternativ markdown=… (wird in typisierte Blöcke zerlegt; <!-- pending: Absicht --> wird Platzhalter). Danach per docs.documents.batch.POST füllen.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['title'], 'properties' => [
            'title' => ['type' => 'string'],
            'placeholders' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Absichten, je ein Platzhalter-Block.'],
            'markdown' => ['type' => 'string', 'description' => 'Alternative zu placeholders: Markdown-Import.'],
            'linkable_type' => ['type' => 'string', 'description' => 'Optional: gleich an ein Objekt hängen (mit linkable_id, optional role).'],
            'linkable_id' => ['type' => 'integer'], 'role' => ['type' => 'string'],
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
            $title = trim((string) ($arguments['title'] ?? ''));
            if ($title === '' || (isset($arguments['placeholders']) && ! is_array($arguments['placeholders']))) {
                return $this->validationError('title (string) fehlt oder placeholders ist kein Array.', $this->getSchema());
            }
            if (! empty($arguments['linkable_type']) && (! preg_match('/^[a-z0-9_.\\\\-]{2,100}$/i', (string) $arguments['linkable_type']) || (int) ($arguments['linkable_id'] ?? 0) <= 0)) {
                return $this->validationError('linkable_type (Morph-Alias) und linkable_id (> 0) gehören zusammen.', $this->getSchema());
            }
            $svc = app(DocumentService::class);
            $doc = $svc->createScaffold($team->id, $context->user->id, $title, array_map('strval', $arguments['placeholders'] ?? []));
            if (! empty($arguments['markdown'])) {
                $svc->applyBatch($doc, $doc->version, array_map(fn ($b) => ['op' => 'insert', 'type' => $b['type']->value, 'content' => $b['content']], MarkdownBlocks::parse((string) $arguments['markdown'])) ?: [['op' => 'insert', 'type' => 'paragraph', 'content' => '']]);
                $doc->refresh();
            }

            if (! empty($arguments['linkable_type']) && ! empty($arguments['linkable_id'])) {
                $svc->link($doc, (string) $arguments['linkable_type'], (int) $arguments['linkable_id'], $arguments['role'] ?? null, $context->user->id);
            }

            return ToolResult::success(['document' => $this->documentToArray($doc, true), 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler beim Anlegen: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['create'], false, 'write', false);
    }
}
