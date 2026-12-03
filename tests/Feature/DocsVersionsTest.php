<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Platform\Docs\Models\Document;
use Platform\Docs\Models\DocumentVersion;
use Tests\TestCase;

class DocsVersionsTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    private function batch(array $ctxArgs, ToolContext $ctx, array $ops)
    {
        $doc = $this->tool('ListDocsTool', $ctxArgs, $ctx)->data['document'];

        return $this->tool('BatchDocsTool', $ctxArgs + ['if_version' => $doc['version'], 'operations' => $ops], $ctx);
    }

    public function test_auto_manual_diff_restore_roundtrip(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $r = $this->tool('CreateDocsTool', ['title' => 'Konzept', 'markdown' => "# Ziel\n\nErster Stand.\n"], $ctx);
        $id = $r->data['document']['id'];
        $a = ['document_id' => $id];
        $blocks = $r->data['document']['blocks'];
        $this->assertSame(0, DocumentVersion::count(), 'leeres Anfangsdokument braucht keine Version');

        // 1. Änderung -> auto-Version des Vorgängerstands
        $r = $this->batch($a, $ctx, [['op' => 'update_text', 'block_id' => $blocks[1]['block_id'], 'content' => 'Zweiter Stand.']]);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertSame(1, DocumentVersion::count());
        $v1 = DocumentVersion::first();
        $this->assertSame('auto', $v1->kind);
        $this->assertSame('Erster Stand.', $v1->snapshot['blocks'][1]['content']);

        // Benannte Version
        $r = $this->tool('CreateVersionDocsTool', $a + ['label' => 'An Kunde verschickt'], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $named = $r->data['version'];
        $this->assertSame('manual', $named['kind']);
        $this->assertSame('An Kunde verschickt', $named['label']);
        // Nochmal bei unverändertem Stand: keine Dublette
        $before = DocumentVersion::count();
        $this->tool('CreateVersionDocsTool', $a + ['label' => 'Final'], $ctx);
        $this->assertSame($before, DocumentVersion::count());

        // Weiter ändern: Block löschen, Titel per Batch nicht möglich -> neuen Block einfügen
        $r = $this->batch($a, $ctx, [['op' => 'delete', 'block_id' => $blocks[0]['block_id']], ['op' => 'insert', 'type' => 'paragraph', 'content' => 'Neu']]);
        $this->assertTrue($r->success, json_encode($r));

        // Diff zur benannten Version
        $r = $this->tool('ListVersionsDocsTool', $a, $ctx);
        $this->assertTrue($r->success);
        $row = collect($r->data['versions'])->firstWhere('label', 'Final');
        $this->assertSame([$blocks[0]['block_id']], $row['diff_to_current']['removed']);
        $this->assertCount(1, $row['diff_to_current']['added']);
        $full = $this->tool('ListVersionsDocsTool', $a + ['version_id' => $row['id']], $ctx);
        $this->assertCount(2, $full->data['version']['snapshot']['blocks']);

        // Wiederherstellen: Inhalt zurück, block_ids stabil, Version steigt, Backup vorhanden
        $verBefore = Document::find($id)->version;
        $r = $this->tool('RestoreVersionDocsTool', $a + ['version_id' => $row['id']], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $now = $r->data['document']['blocks'];
        $this->assertSame(['Zweiter Stand.'], array_values(array_filter(array_column($now, 'content'), fn ($c) => str_contains($c, 'Stand'))));
        $this->assertSame(array_column($blocks, 'block_id'), array_column($now, 'block_id'));
        $this->assertGreaterThan($verBefore, $r->data['document']['version']);
        $backup = DocumentVersion::find($r->data['backup_version_id']);
        $this->assertSame('before_restore', $backup->kind);

        // Umkehrbar: auf das Backup zurück ergibt den 'Neu'-Stand
        $r = $this->tool('RestoreVersionDocsTool', $a + ['version_id' => $backup->id], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertContains('Neu', array_column($r->data['document']['blocks'], 'content'));
        $this->assertCount(2, $r->data['document']['blocks']);

        // Fremde Version / unbekannte ID
        $this->assertSame('NOT_FOUND', $this->tool('RestoreVersionDocsTool', $a + ['version_id' => 99999], $ctx)->errorCode);
    }

    public function test_auto_versions_pruned_manual_kept(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        config(['docs.versions.keep_auto' => 5]);
        $r = $this->tool('CreateDocsTool', ['title' => 'P', 'markdown' => 'x'], $ctx);
        $a = ['document_id' => $r->data['document']['id']];
        $bid = $r->data['document']['blocks'][0]['block_id'];
        $this->tool('CreateVersionDocsTool', $a + ['label' => 'Bleibt'], $ctx);
        for ($i = 0; $i < 12; $i++) {
            $this->batch($a, $ctx, [['op' => 'update_text', 'block_id' => $bid, 'content' => 'v'.$i]]);
        }
        $this->assertSame(5, DocumentVersion::where('kind', 'auto')->count());
        $this->assertSame(1, DocumentVersion::where('kind', 'manual')->count());
    }

    public function test_ui_save_creates_version(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $r = $this->tool('CreateDocsTool', ['title' => 'U', 'markdown' => 'alt'], $ctx);
        $doc = Document::find($r->data['document']['id']);
        $bid = $r->data['document']['blocks'][0]['block_id'];
        $svc = app(\Platform\Docs\Services\DocumentService::class);
        $svc->saveEdits($doc, 'U neu', [$bid => 'neu'], $d['user']->id);
        $v = DocumentVersion::first();
        $this->assertSame('alt', $v->snapshot['blocks'][0]['content']);
        $this->assertSame('U', $v->snapshot['document']['title']);
        $before = DocumentVersion::count();
        $svc->saveEdits($doc->refresh(), 'U neu', [$bid => 'neu'], $d['user']->id);
        $this->assertSame($before, DocumentVersion::count(), 'unveränderte Speicherung erzeugt keine Version');
    }
}
