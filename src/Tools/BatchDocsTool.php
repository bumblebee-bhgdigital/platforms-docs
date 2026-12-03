<?php

namespace Platform\Docs\Tools;

use Platform\Core\Contracts\ToolContext;
use Platform\Core\Contracts\ToolContract;
use Platform\Core\Contracts\ToolMetadataContract;
use Platform\Core\Contracts\ToolResult;
use Platform\Docs\Services\DocumentService;
use Platform\Docs\Services\VersionConflict;
use Platform\Docs\Tools\Concerns\HandlesDocs;

class BatchDocsTool implements ToolContract, ToolMetadataContract
{
    use HandlesDocs;

    public function getName(): string
    {
        return 'docs.documents.batch.POST';
    }

    public function getDescription(): string
    {
        return 'POST /docs/batch - Operationen auf Blöcken, alle oder keine, mit Versionsprüfung. if_version = Version aus docs.documents.GET; bei Konflikt kommt VERSION_CONFLICT mit aktuellem Stand. '
            .'Operationen: insert {after|before: block_id (sonst Ende), type, content}, replace {block_id, blocks:[{type,content}]} (z. B. Platzhalter ersetzen), delete {block_id}, move {block_id, after|before}, update_text {block_id, content}.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'required' => ['document_id', 'if_version', 'operations'], 'properties' => [
            'document_id' => ['type' => 'string'],
            'if_version' => ['type' => 'integer'],
            'operations' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['op'], 'properties' => [
                'op' => ['type' => 'string', 'enum' => ['insert', 'replace', 'delete', 'move', 'update_text']],
                'block_id' => ['type' => 'string'], 'after' => ['type' => 'string'], 'before' => ['type' => 'string'],
                'type' => ['type' => 'string', 'description' => 'heading|paragraph|list|code|quote|divider|table|pending'],
                'content' => ['type' => 'string'],
                'blocks' => ['type' => 'array', 'items' => ['type' => 'object']],
            ]]],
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
            if (empty($arguments['document_id']) || ! isset($arguments['if_version']) || ! is_numeric($arguments['if_version']) || empty($arguments['operations']) || ! is_array($arguments['operations'])) {
                return $this->validationError('document_id, if_version und operations (nicht leer) sind Pflicht.', $this->getSchema());
            }
            $doc = $this->findDocument($arguments, $team->id);
            if (! $doc) {
                return ToolResult::error('NOT_FOUND', 'Dokument nicht gefunden.');
            }
            try {
                $doc = app(DocumentService::class)->applyBatch($doc, (int) $arguments['if_version'], $arguments['operations'], $context->user->id);
            } catch (VersionConflict $e) {
                return ToolResult::error('VERSION_CONFLICT', json_encode(['message' => $e->getMessage(), 'current_version' => $e->currentVersion, 'blocks' => $e->blocks], JSON_UNESCAPED_UNICODE));
            } catch (\InvalidArgumentException $e) {
                return $this->validationError($e->getMessage().' Es wurde nichts geändert.', $this->getSchema());
            }

            return ToolResult::success(['document' => $this->documentToArray($doc, true), 'team_id' => $team->id]);
        } catch (\Throwable $e) {
            return ToolResult::error('EXECUTION_ERROR', 'Fehler im Batch: '.$e->getMessage());
        }
    }

    public function getMetadata(): array
    {
        return $this->toolMetadata('action', ['batch', 'update'], false, 'write', false);
    }
}
