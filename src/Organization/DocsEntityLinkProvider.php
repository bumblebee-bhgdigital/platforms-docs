<?php

namespace Platform\Docs\Organization;

use Illuminate\Database\Eloquent\Builder;
use Platform\Docs\Enums\DocumentStatus;
use Platform\Docs\Models\Document;
use Platform\Organization\Contracts\EntityLinkProvider;
use Platform\Organization\Contracts\HasMetricDefinitions;

/** Dokumente lassen sich an Knoten der Organisation hängen (DimensionLinks); Kennzahlen je Knoten. */
class DocsEntityLinkProvider implements EntityLinkProvider, HasMetricDefinitions
{
    public function morphAliases(): array
    {
        return [Document::MORPH_ALIAS];
    }

    public function linkTypeConfig(): array
    {
        return [
            Document::MORPH_ALIAS => ['label' => 'Dokumente', 'singular' => 'Dokument', 'icon' => 'document-text', 'route' => 'docs.documents.show'],
        ];
    }

    public function applyEagerLoading(Builder $query, string $morphAlias, string $fqcn): void
    {
        $query->withCount('blocks');
    }

    public function extractMetadata(string $morphAlias, mixed $model): array
    {
        return [
            'status' => $model->status?->value,
            'block_count' => (int) ($model->blocks_count ?? 0),
        ];
    }

    public function metadataDisplayRules(): array
    {
        return [
            Document::MORPH_ALIAS => [
                ['field' => 'block_count', 'format' => 'count', 'suffix' => 'Blöcke'],
            ],
        ];
    }

    public function timeTrackableCascades(): array
    {
        return [];
    }

    public function activityChildren(string $morphAlias, array $linkableIds): array
    {
        return [];
    }

    public function metrics(string $morphAlias, array $linksByEntity): array
    {
        if ($morphAlias !== Document::MORPH_ALIAS) {
            return [];
        }
        $ids = array_values(array_unique(array_merge([], ...array_values($linksByEntity))));
        if ($ids === []) {
            return [];
        }
        $docs = Document::whereIn('id', $ids)->get(['id', 'status'])->keyBy('id');

        $result = [];
        foreach ($linksByEntity as $entityId => $docIds) {
            $total = $done = 0;
            foreach ($docIds as $id) {
                $d = $docs[$id] ?? null;
                if (! $d) {
                    continue;
                }
                $total++;
                $done += $d->status === DocumentStatus::DONE ? 1 : 0;
            }
            $result[$entityId] = ['docs_documents_total' => $total, 'docs_documents_done' => $done];
        }

        return $result;
    }

    public function metricDefinitions(): array
    {
        return [
            'docs_documents_total' => ['label' => 'Dokumente (gesamt)', 'group' => 'docs', 'direction' => 'neutral', 'unit' => 'count', 'dimension' => 'org_capital', 'type' => 'stock', 'aggregation_mode' => 'rolled_up', 'basis' => 'stichtag'],
            'docs_documents_done' => ['label' => 'Dokumente (fertig)', 'group' => 'docs', 'direction' => 'up', 'unit' => 'count', 'pair' => 'docs_documents_total', 'dimension' => 'org_capital', 'type' => 'stock', 'aggregation_mode' => 'rolled_up', 'basis' => 'stichtag'],
        ];
    }
}
