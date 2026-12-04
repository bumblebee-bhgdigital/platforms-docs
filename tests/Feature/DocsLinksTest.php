<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Tests\TestCase;

class DocsLinksTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    public function test_link_unlink_list_by_object(): void
    {
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $r = $this->tool('CreateDocsTool', ['title' => 'Protokoll', 'markdown' => 'x', 'linkable_type' => 'management_book_meeting', 'linkable_id' => 7, 'role' => 'protocol'], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $id = $r->data['document']['id'];
        $this->assertSame('protocol', $r->data['document']['links'][0]['role']);
        $b = $this->tool('CreateDocsTool', ['title' => 'Konzept', 'markdown' => 'y'], $ctx)->data['document']['id'];

        foreach ([['planner_project', 3, 'concept'], ['management_book_committee', 2, null], ['organization_entity', 11, 'template']] as [$t, $i, $role]) {
            $r = $this->tool('CreateLinkDocsTool', ['document_id' => $id, 'linkable_type' => $t, 'linkable_id' => $i, 'role' => $role], $ctx);
            $this->assertTrue($r->success, json_encode($r));
        }
        // idempotent, Rolle wird aktualisiert
        $r = $this->tool('CreateLinkDocsTool', ['document_id' => $id, 'linkable_type' => 'planner_project', 'linkable_id' => 3, 'role' => 'protocol'], $ctx);
        $this->assertSame('protocol', $r->data['link']['role']);
        $this->tool('CreateLinkDocsTool', ['document_id' => $b, 'linkable_type' => 'management_book_meeting', 'linkable_id' => 7, 'role' => 'concept'], $ctx);

        $r = $this->tool('ListLinksDocsTool', ['document_id' => $id], $ctx);
        $this->assertCount(4, $r->data['links']);

        // Am Objekt sichtbar
        $r = $this->tool('ListLinksDocsTool', ['linkable_type' => 'management_book_meeting', 'linkable_id' => 7], $ctx);
        $this->assertCount(2, $r->data['links']);
        $r = $this->tool('ListLinksDocsTool', ['linkable_type' => 'management_book_meeting', 'linkable_id' => 7, 'role' => 'concept'], $ctx);
        $this->assertCount(1, $r->data['links']);
        $this->assertSame('Konzept', $r->data['links'][0]['document']['title']);

        // Dokumentenliste filtert nach Kontext
        $r = $this->tool('ListDocsTool', ['linkable_type' => 'management_book_meeting', 'linkable_id' => 7], $ctx);
        $this->assertSame(2, $r->data['total']);

        $r = $this->tool('DeleteLinkDocsTool', ['document_id' => $id, 'linkable_type' => 'planner_project', 'linkable_id' => 3], $ctx);
        $this->assertTrue($r->data['deleted']);
        $this->assertFalse($this->tool('DeleteLinkDocsTool', ['document_id' => $id, 'linkable_type' => 'planner_project', 'linkable_id' => 3], $ctx)->data['deleted']);
        $this->assertCount(3, $this->tool('ListLinksDocsTool', ['document_id' => $id], $ctx)->data['links']);

        // Validierung
        $this->assertSame('VALIDATION_ERROR', $this->tool('CreateLinkDocsTool', ['document_id' => $id, 'linkable_type' => '!!', 'linkable_id' => 1], $ctx)->errorCode);
        $this->assertSame('VALIDATION_ERROR', $this->tool('CreateDocsTool', ['title' => 'Z', 'linkable_type' => '!!', 'linkable_id' => 1], $ctx)->errorCode);
        $this->assertSame('VALIDATION_ERROR', $this->tool('ListLinksDocsTool', [], $ctx)->errorCode);

        // Löschen des Dokuments (Soft) entfernt es aus der Objekt-Sicht nicht automatisch, Hard-Delete kaskadiert
        \Platform\Docs\Models\Document::find($b)->forceDelete();
        $this->assertSame(0, \Platform\Docs\Models\DocumentLink::where('document_id', $b)->count());
    }

    public function test_linked_documents_component_links_with_role_and_unlinks(): void
    {
        $d = $this->seedUsers();
        $doc = \Platform\Docs\Models\Document::create(['team_id' => $d['teamId'], 'title' => 'Sitzungsprotokoll', 'status' => 'draft']);

        $c = new \Platform\Docs\Livewire\LinkedDocuments();
        $c->mount('management_book_meeting', 7);
        $c->linkRole = 'protocol';
        $c->linkDocument($doc->id);
        $link = \Platform\Docs\Models\DocumentLink::where('document_id', $doc->id)->first();
        $this->assertSame('protocol', $link->role);
        $this->assertSame('management_book_meeting', $link->linkable_type);

        $c->unlinkDocument($doc->id);
        $this->assertSame(0, \Platform\Docs\Models\DocumentLink::where('document_id', $doc->id)->count());
    }

    public function test_morph_alias_and_entity_provider(): void
    {
        $this->assertSame(\Platform\Docs\Models\Document::class, \Illuminate\Database\Eloquent\Relations\Relation::getMorphedModel('docs_document'));
        if (! interface_exists(\Platform\Organization\Contracts\EntityLinkProvider::class)) {
            $this->markTestSkipped('Organization nicht installiert');
        }
        $p = new \Platform\Docs\Organization\DocsEntityLinkProvider();
        $this->assertSame(['docs_document'], $p->morphAliases());
        $d = $this->seedUsers();
        $doc = \Platform\Docs\Models\Document::create(['team_id' => $d['teamId'], 'title' => 'a', 'status' => 'done']);
        $m = $p->metrics('docs_document', [5 => [$doc->id]]);
        $this->assertSame(['docs_documents_total' => 1, 'docs_documents_done' => 1], $m[5]);
    }
}
