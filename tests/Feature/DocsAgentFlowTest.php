<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Tests\TestCase;

/** Agent-Ablauf: Protokoll als Gerüst anlegen, per Batch füllen, an Sitzung hängen, exportieren. */
class DocsAgentFlowTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    public function test_protocol_scaffold_batch_link_export(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);

        $r = $this->tool('CreateDocsTool', ['title' => 'Protokoll', 'placeholders' => ['Teilnehmer', 'Beschlüsse']], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $id = $r->data['document']['id'];

        $doc = $this->tool('ListDocsTool', ['document_id' => $id], $ctx)->data['document'];
        $this->assertSame(2, $doc['open_placeholders']);
        [$p1, $p2] = array_column($doc['blocks'], 'block_id');

        $r = $this->tool('BatchDocsTool', ['document_id' => $id, 'if_version' => $doc['version'], 'operations' => [
            ['op' => 'replace', 'block_id' => $p1, 'blocks' => [['type' => 'paragraph', 'content' => 'Anna, Ben']]],
            ['op' => 'replace', 'block_id' => $p2, 'blocks' => [['type' => 'paragraph', 'content' => 'Budget freigegeben']]],
        ]], $ctx);
        $this->assertTrue($r->success, json_encode($r));

        // veraltete Version -> Konflikt statt Überschreiben
        $r = $this->tool('BatchDocsTool', ['document_id' => $id, 'if_version' => $doc['version'], 'operations' => [['op' => 'delete', 'block_id' => $p1]]], $ctx);
        $this->assertSame('VERSION_CONFLICT', $r->errorCode);
        $this->assertFalse($r->success);

        $r = $this->tool('CreateLinkDocsTool', ['document_id' => $id, 'linkable_type' => 'management_book_meeting', 'linkable_id' => 5, 'role' => 'protocol'], $ctx);
        $this->assertTrue($r->success, json_encode($r));

        $r = $this->tool('ExportDocsTool', ['document_id' => $id], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertStringContainsString('Anna, Ben', $r->data['content']);
        $this->assertStringContainsString('Budget freigegeben', $r->data['content']);

        // Fehlende Parameter -> Fehler mit Schema
        $r = $this->tool('BatchDocsTool', [], $ctx);
        $this->assertFalse($r->success);
        $this->assertStringContainsString('Erwartetes Schema', $r->error);
    }

    public function test_pending_list_and_replace_with_multiple_blocks(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);

        $id = $this->tool('CreateDocsTool', ['title' => 'Konzept', 'placeholders' => ['Ziel', 'Ergebnisse']], $ctx)->data['document']['id'];
        $doc = $this->tool('ListDocsTool', ['document_id' => $id], $ctx)->data['document'];
        $this->assertSame(['pending', 'pending'], array_column($doc['blocks'], 'type'));
        [$p1, $p2] = array_column($doc['blocks'], 'block_id');

        $r = $this->tool('BatchDocsTool', ['document_id' => $id, 'if_version' => $doc['version'], 'operations' => [
            ['op' => 'replace', 'block_id' => $p1, 'blocks' => [['type' => 'heading', 'content' => '## Ziel'], ['type' => 'paragraph', 'content' => 'Drei Ergebnisse']]],
        ]], $ctx);
        $this->assertTrue($r->success, json_encode($r));

        $r = $this->tool('ListDocsTool', ['document_id' => $id, 'only_pending' => true], $ctx);
        $this->assertSame([$p2], array_column($r->data['document']['blocks'], 'block_id'));
        $this->assertSame(1, $r->data['document']['open_placeholders']);
    }
}
