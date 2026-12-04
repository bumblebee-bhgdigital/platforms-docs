<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Docs\Enums\BlockType;
use Platform\Docs\Services\DataBlocks;
use Platform\Docs\Services\MarkdownBlocks;
use Tests\TestCase;

class DocsDataBlocksTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    public function test_normalize_validates_and_renders(): void
    {
        $c = DataBlocks::normalize(BlockType::CHART, json_encode(['kind' => 'bar', 'labels' => ['Q1', 'Q2'], 'series' => [['name' => 'Umsatz', 'values' => [1, '2.5']]]]));
        $this->assertSame([1, 2.5], DataBlocks::decode($c)['series'][0]['values']);
        $this->assertStringContainsString('| Q2 | 2.5 |', DataBlocks::toMarkdown(BlockType::CHART, $c));
        $this->assertSame('Frist 24.12.2026', DataBlocks::toMarkdown(BlockType::DATE, DataBlocks::normalize(BlockType::DATE, '{"date":"2026-12-24","label":"Frist"}')));
        $this->assertSame('@Anna', DataBlocks::toMarkdown(BlockType::MENTION, DataBlocks::normalize(BlockType::MENTION, '{"kind":"user","id":3,"label":"Anna"}')));
        $this->assertSame('Projekt X', MarkdownBlocks::render([['type' => 'reference', 'content' => '{"type":"nope_type","id":1,"title":"Projekt X"}']]) === "Projekt X\n" ? 'Projekt X' : 'fail');
        $this->assertSame([['A', 'B'], ['1', '2']], DataBlocks::tableRows("| A | B |\n| --- | --- |\n| 1 | 2 |"));
    }

    public function test_invalid_content_is_rejected(): void
    {
        foreach ([[BlockType::CHART, '{"kind":"pie","labels":["a"],"series":[]}'], [BlockType::DATE, '{"date":"2026-13-01"}'], [BlockType::MENTION, '{"kind":"team","id":1}'], [BlockType::REFERENCE, 'kein json']] as [$t, $c]) {
            try {
                DataBlocks::normalize($t, $c);
                $this->fail($t->value);
            } catch (\InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }
}
