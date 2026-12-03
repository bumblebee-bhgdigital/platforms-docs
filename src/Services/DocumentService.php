<?php

namespace Platform\Docs\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Models\Block;
use Platform\Docs\Models\Document;

/**
 * Dokument-Operationen, die UI und MCP gemeinsam nutzen.
 */
class DocumentService
{
    /**
     * Gerüst anlegen: Titel + je Abschnitt ein Platzhalter-Block mit Absicht.
     *
     * @param array<int, string> $intents
     */
    public function createScaffold(int $teamId, ?int $userId, string $title, array $intents): Document
    {
        return DB::transaction(function () use ($teamId, $userId, $title, $intents) {
            $doc = Document::create(['team_id' => $teamId, 'title' => $title, 'created_by_user_id' => $userId]);
            $pos = 0;
            foreach ($intents as $intent) {
                Block::create([
                    'document_id' => $doc->id,
                    'type' => BlockType::PENDING,
                    'content' => (string) $intent,
                    'position' => ++$pos,
                ]);
            }

            return $doc;
        });
    }

    /** @return Collection<int, Block> */
    public function pendingBlocks(Document $doc): Collection
    {
        return $doc->blocks()->where('type', BlockType::PENDING->value)->get();
    }

    /**
     * Platzhalter durch einen oder mehrere Blöcke ersetzen (ein Schritt, atomar).
     * Der erste neue Block übernimmt die Position des Platzhalters, nachfolgende Blöcke rücken nach.
     *
     * @param array<int, array{type: BlockType|string, content: string}> $new
     * @return Collection<int, Block> die neu angelegten Blöcke
     */
    public function replacePending(Document $doc, string $blockId, array $new): Collection
    {
        if ($new === []) {
            throw new \InvalidArgumentException('Mindestens ein Ersatz-Block erforderlich.');
        }

        return DB::transaction(function () use ($doc, $blockId, $new) {
            $pending = Block::where('document_id', $doc->id)->where('block_id', $blockId)->lockForUpdate()->first();
            if (! $pending || $pending->type !== BlockType::PENDING) {
                throw new \InvalidArgumentException('Block ist kein offener Platzhalter dieses Dokuments.');
            }
            $count = count($new);
            Block::where('document_id', $doc->id)->where('position', '>', $pending->position)->increment('position', $count - 1);

            $pos = $pending->position;
            $created = collect();
            foreach ($new as $b) {
                $type = $b['type'] instanceof BlockType ? $b['type'] : BlockType::from($b['type']);
                $created->push(Block::create([
                    'document_id' => $doc->id,
                    'type' => $type,
                    'content' => (string) $b['content'],
                    'position' => $pos++,
                ]));
            }
            $pending->delete();
            $doc->update(['version' => $doc->version + 1]);

            return $created;
        });
    }
}
