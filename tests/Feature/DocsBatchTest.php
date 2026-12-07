<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Platform\Docs\Models\DocumentVersion;
use Tests\TestCase;

/** Batch: alle Operationen, Atomarität, if_version-Konflikt mit aktuellem Stand, parallele Änderungen. */
class DocsBatchTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    private function contents(array $a, ToolContext $ctx): array
    {
        return array_column($this->tool('ListDocsTool', $a, $ctx)->data['document']['blocks'], 'content');
    }

    public function test_all_operations_in_one_batch_create_one_version(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $r = $this->tool('CreateDocsTool', ['title' => 'Doc', 'markdown' => "A\n\nB\n\nC\n"], $ctx);
        $a = ['document_id' => $r->data['document']['id']];
        $doc = $this->tool('ListDocsTool', $a, $ctx)->data['document'];
        [$A, $B, $C] = array_column($doc['blocks'], 'block_id');

        $r = $this->tool('BatchDocsTool', $a + ['if_version' => $doc['version'], 'operations' => [
            ['op' => 'insert', 'after' => $A, 'type' => 'paragraph', 'content' => 'X'],
            ['op' => 'insert', 'before' => $A, 'type' => 'paragraph', 'content' => 'W'],
            ['op' => 'update_text', 'block_id' => $B, 'content' => 'B2'],
            ['op' => 'move', 'block_id' => $C, 'before' => $A],
            ['op' => 'replace', 'block_id' => $A, 'blocks' => [['type' => 'paragraph', 'content' => 'A2']]],
            ['op' => 'delete', 'block_id' => $B],
        ]], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertSame(['W', 'C', 'A2', 'X'], $this->contents($a, $ctx));
        $this->assertSame($doc['version'] + 1, $r->data['document']['version']);
        $this->assertSame(1, DocumentVersion::count());
    }

    public function test_failing_operation_rolls_back_everything(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $r = $this->tool('CreateDocsTool', ['title' => 'Doc', 'markdown' => "A\n\nB\n"], $ctx);
        $a = ['document_id' => $r->data['document']['id']];
        $doc = $this->tool('ListDocsTool', $a, $ctx)->data['document'];
        $A = $doc['blocks'][0]['block_id'];

        $r = $this->tool('BatchDocsTool', $a + ['if_version' => $doc['version'], 'operations' => [
            ['op' => 'update_text', 'block_id' => $A, 'content' => 'geändert'],
            ['op' => 'delete', 'block_id' => 'gibt-es-nicht'],
        ]], $ctx);
        $this->assertFalse($r->success);
        $this->assertSame('VALIDATION_ERROR', $r->errorCode);
        $after = $this->tool('ListDocsTool', $a, $ctx)->data['document'];
        $this->assertSame($doc['version'], $after['version']);
        $this->assertSame(['A', 'B'], array_column($after['blocks'], 'content'));
    }

    public function test_parallel_changes_nothing_lost_and_conflict_returns_current_state(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $r = $this->tool('CreateDocsTool', ['title' => 'Doc', 'markdown' => "A\n\nB\n"], $ctx);
        $a = ['document_id' => $r->data['document']['id']];
        $doc = $this->tool('ListDocsTool', $a, $ctx)->data['document'];
        [$A, $B] = array_column($doc['blocks'], 'block_id');

        // Beide lesen dieselbe Version
        $one = $this->tool('BatchDocsTool', $a + ['if_version' => $doc['version'], 'operations' => [['op' => 'update_text', 'block_id' => $A, 'content' => 'von eins']]], $ctx);
        $two = $this->tool('BatchDocsTool', $a + ['if_version' => $doc['version'], 'operations' => [['op' => 'update_text', 'block_id' => $B, 'content' => 'von zwei']]], $ctx);
        $this->assertTrue($one->success);
        $this->assertFalse($two->success);
        $this->assertSame('VERSION_CONFLICT', $two->errorCode);
        $payload = json_decode($two->error, true);
        $this->assertSame($doc['version'] + 1, $payload['current_version']);
        $this->assertSame(['von eins', 'B'], array_column($payload['blocks'], 'content'));

        // Zweiter setzt auf dem aktuellen Stand erneut auf: beide Änderungen bleiben erhalten
        $two = $this->tool('BatchDocsTool', $a + ['if_version' => $payload['current_version'], 'operations' => [['op' => 'update_text', 'block_id' => $B, 'content' => 'von zwei']]], $ctx);
        $this->assertTrue($two->success, json_encode($two));
        $this->assertSame(['von eins', 'von zwei'], $this->contents($a, $ctx));
    }
}
