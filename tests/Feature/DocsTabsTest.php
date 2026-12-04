<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Tests\TestCase;

/** Tabs: anlegen, umbenennen, sortieren, löschen; Blöcke je Tab; Batch mit Tab; Export je Tab; Versionen. */
class DocsTabsTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    public function test_tabs_end_to_end(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $id = $this->tool('CreateDocsTool', ['title' => 'Doku', 'markdown' => "# Konzept\n\nText.\n"], $ctx)->data['document']['id'];

        $r = $this->tool('ListTabsDocsTool', ['document_id' => $id], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertCount(1, $r->data['tabs']);
        $first = $r->data['tabs'][0]['tab_id'];
        $this->assertSame(2, $r->data['tabs'][0]['block_count']);

        $r = $this->tool('CreateTabDocsTool', ['document_id' => $id, 'title' => 'Anhang'], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $second = $r->data['tab']['tab_id'];
        $this->assertSame(0, $r->data['tab']['block_count']);
        $this->assertFalse($this->tool('CreateTabDocsTool', ['document_id' => $id, 'title' => '  '], $ctx)->success);

        // Batch ohne Tab bei mehreren Tabs: Fehler, nichts geändert
        $version = $this->tool('ListDocsTool', ['document_id' => $id], $ctx)->data['document']['version'];
        $ops = [['op' => 'insert', 'type' => 'paragraph', 'content' => 'Im Anhang']];
        $r = $this->tool('BatchDocsTool', ['document_id' => $id, 'if_version' => $version, 'operations' => $ops], $ctx);
        $this->assertSame('VALIDATION_ERROR', $r->errorCode);

        $r = $this->tool('BatchDocsTool', ['document_id' => $id, 'if_version' => $version, 'operations' => $ops, 'tab_id' => $second], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $blocks = $r->data['document']['blocks'];
        $this->assertCount(3, $blocks);
        $this->assertSame($second, $blocks[2]['tab_id']);
        $this->assertSame($first, $blocks[0]['tab_id']);
        $newVersion = $r->data['document']['version'];

        // Block eines anderen Tabs ist im Tab nicht adressierbar
        $r = $this->tool('BatchDocsTool', ['document_id' => $id, 'if_version' => $newVersion, 'tab_id' => $second, 'operations' => [['op' => 'delete', 'block_id' => $blocks[0]['block_id']]]], $ctx);
        $this->assertSame('VALIDATION_ERROR', $r->errorCode);

        // Export: ein Tab / alles
        $r = $this->tool('ExportDocsTool', ['document_id' => $id, 'tab_id' => $second, 'include_title' => false], $ctx);
        $this->assertSame("Im Anhang\n", $r->data['content']);
        $all = $this->tool('ExportDocsTool', ['document_id' => $id, 'include_title' => false], $ctx)->data['content'];
        $this->assertStringContainsString('<!-- tab: Anhang -->', $all);
        $this->assertStringContainsString("Im Anhang", $all);

        // Sortieren: Anhang nach vorn; Block-Reihenfolge folgt
        $r = $this->tool('UpdateTabDocsTool', ['document_id' => $id, 'tab_id' => $second, 'position' => 1, 'title' => 'Anlagen'], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertSame([$second, $first], array_column($r->data['tabs'], 'tab_id'));
        $this->assertSame('Anlagen', $r->data['tab']['title']);
        $contents = array_column($this->tool('ListDocsTool', ['document_id' => $id], $ctx)->data['document']['blocks'], 'content');
        $this->assertSame('Im Anhang', $contents[0]);

        // Löschen: Blöcke weg, letzter Tab bleibt; Wiederherstellen über Version bringt den Tab zurück
        $r = $this->tool('DeleteTabDocsTool', ['document_id' => $id, 'tab_id' => $second], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertCount(1, $r->data['tabs']);
        $this->assertFalse($this->tool('DeleteTabDocsTool', ['document_id' => $id, 'tab_id' => $first], $ctx)->success);
        $this->assertCount(2, $this->tool('ListDocsTool', ['document_id' => $id], $ctx)->data['document']['blocks']);

        $versions = $this->tool('ListVersionsDocsTool', ['document_id' => $id], $ctx)->data;
        $versionId = $versions['versions'][0]['id'];
        $r = $this->tool('RestoreVersionDocsTool', ['document_id' => $id, 'version_id' => $versionId], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $doc = $this->tool('ListDocsTool', ['document_id' => $id], $ctx)->data['document'];
        $this->assertSame([$second, $first], array_column($doc['tabs'], 'tab_id'));
        $this->assertCount(3, $doc['blocks']);
    }

    public function test_duplicate_copies_tabs(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $id = $this->tool('CreateDocsTool', ['title' => 'Doku', 'markdown' => "Eins\n"], $ctx)->data['document']['id'];
        $this->tool('CreateTabDocsTool', ['document_id' => $id, 'title' => 'Zwei'], $ctx);
        $copy = $this->tool('DuplicateDocsTool', ['document_id' => $id], $ctx)->data['document'];
        $this->assertSame(['Tab 1', 'Zwei'], array_column($copy['tabs'], 'title'));
        $this->assertSame($copy['tabs'][0]['tab_id'], $copy['blocks'][0]['tab_id']);
    }
}
