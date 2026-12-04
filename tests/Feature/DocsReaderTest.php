<?php

namespace Tests\Feature;

use Platform\Docs\Enums\BlockType;
use Platform\Docs\Models\Block;

require_once __DIR__ . '/DocsTestHarness.php';

class DocsReaderTest extends \Tests\TestCase
{
    use DocsTestHarness;

    public function test_html_escapes_and_renders_markdown(): void
    {
        $this->bootDocs();
        $r = \Platform\Docs\Services\DocumentReader::class;
        $this->assertStringContainsString('<strong>x</strong>', $r::html(BlockType::PARAGRAPH, '**x**'));
        $this->assertStringNotContainsString('<script>', $r::html(BlockType::PARAGRAPH, '<script>alert(1)</script>'));
        $this->assertStringContainsString('<table>', $r::html(BlockType::TABLE, "| a | b |\n| --- | --- |\n| 1 | 2 |"));
        $this->assertSame('<h2>Titel &amp; Co</h2>', $r::html(BlockType::HEADING, '## Titel & Co'));
    }

    public function test_toc_lists_headings_only(): void
    {
        $this->bootDocs();
        $blocks = [
            new Block(['block_id' => 'a', 'type' => BlockType::HEADING, 'content' => '# Eins']),
            new Block(['block_id' => 'b', 'type' => BlockType::PARAGRAPH, 'content' => 'Text']),
            new Block(['block_id' => 'c', 'type' => BlockType::HEADING, 'content' => '### Drei']),
        ];
        $toc = \Platform\Docs\Services\DocumentReader::toc($blocks);
        $this->assertSame([['block_id' => 'a', 'level' => 1, 'text' => 'Eins'], ['block_id' => 'c', 'level' => 3, 'text' => 'Drei']], $toc);
    }
}
