<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Tests\TestCase;

/** Basis-Tools: Anlegen, Lesen, Batch, Export (inkl. Titel), Löschen, Duplizieren, Status, Prüfung. */
class DocsToolsTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    public function test_basics_end_to_end(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);

        $r = $this->tool('CreateDocsTool', ['title' => 'Konzept', 'markdown' => "# Ziel\n\nText hier.\n\n- a\n- b\n"], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $id = $r->data['document']['id'];

        // Export: Titel als H1 voran, einmal; Import-Roundtrip bleibt verlustfrei
        $r = $this->tool('ExportDocsTool', ['document_id' => $id], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertStringStartsWith("# Konzept\n\n# Ziel\n", $r->data['content']);
        $r = $this->tool('ExportDocsTool', ['document_id' => $id, 'include_title' => false], $ctx);
        $this->assertStringStartsWith("# Ziel\n", $r->data['content']);

        // Status ändern + Titel
        $r = $this->tool('UpdateDocsTool', ['document_id' => $id, 'status' => 'done'], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertSame('done', $r->data['document']['status']);
        $r = $this->tool('UpdateDocsTool', ['document_id' => $id, 'status' => 'bogus'], $ctx);
        $this->assertFalse($r->success);
        $this->assertSame('VALIDATION_ERROR', $r->errorCode);
        $r = $this->tool('UpdateDocsTool', ['document_id' => $id, 'title' => 'Konzept v2'], $ctx);
        $this->assertSame('Konzept v2', $r->data['document']['title']);

        // Duplizieren: neue IDs, gleicher Inhalt, Entwurf
        $r = $this->tool('DuplicateDocsTool', ['document_id' => $id], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $copy = $r->data['document'];
        $this->assertNotSame($id, $copy['id']);
        $this->assertSame('Konzept v2 (Kopie)', $copy['title']);
        $this->assertSame('draft', $copy['status']);
        $orig = $this->tool('ListDocsTool', ['document_id' => $id], $ctx)->data['document']['blocks'];
        $this->assertCount(count($orig), $copy['blocks']);
        $this->assertSame(array_column($orig, 'content'), array_column($copy['blocks'], 'content'));
        $this->assertEmpty(array_intersect(array_column($orig, 'block_id'), array_column($copy['blocks'], 'block_id')));

        // Prüfung
        $r = $this->tool('PreviewDocsTool', ['document_id' => $id], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertArrayHasKey('summary', $r->data);
        $this->assertArrayHasKey('outline', $r->data);

        // Löschen (Soft) + nicht mehr auffindbar + Wiederherstellen
        $r = $this->tool('DeleteDocsTool', ['document_id' => $copy['id']], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertSame('NOT_FOUND', $this->tool('ListDocsTool', ['document_id' => $copy['id']], $ctx)->errorCode);
        $this->assertSame(1, \Platform\Docs\Models\Document::withTrashed()->whereKey($copy['id'])->count());
        $r = $this->tool('RestoreDocsTool', ['document_id' => $copy['id']], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertTrue($this->tool('ListDocsTool', ['document_id' => $copy['id']], $ctx)->success);

        // Fremdes Team
        $other = new ToolContext($d['other'], null);
        $this->assertFalse($this->tool('DeleteDocsTool', ['document_id' => $id, 'team_id' => $d['teamId']], $other)->success);
    }

    public function test_preview_finds_problems(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $r = $this->tool('CreateDocsTool', ['title' => 'X', 'markdown' => "# A\n\n### Sprung\n\n## \n\n| a | b |\n|---|---|\n| 1 |\n\n<!-- pending: Ziel -->\n"], $ctx);
        $id = $r->data['document']['id'];
        $r = $this->tool('PreviewDocsTool', ['document_id' => $id], $ctx);
        $codes = array_column($r->data['issues'], 'code');
        $this->assertContains('pending', $codes);
        $this->assertContains('heading_skip', $codes);
        $this->assertContains('empty_heading', $codes);
        $this->assertContains('table_columns', $codes);
        $this->assertSame(1, $r->data['summary']['placeholders']);
    }
}
