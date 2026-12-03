<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Illuminate\Support\Facades\DB;
use Platform\Core\Contracts\ToolContext;
use Platform\Docs\Models\Comment;
use Tests\TestCase;

class DocsCommentsTest extends TestCase
{
    use DocsTestHarness;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDocs();
    }

    public function test_threads_replies_resolve_and_agent_change_with_reference(): void
    {
        $d = $this->seedUsers();
        $owner = new ToolContext($d['user'], $d['team']);
        // zweiter Teilnehmer (Agent/Kollege) im selben Team
        DB::table('team_user')->insert(['team_id' => $d['teamId'], 'user_id' => $d['other']->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $agent = new ToolContext($d['other']->fresh(), $d['team']);

        $r = $this->tool('CreateDocsTool', ['title' => 'Angebot', 'markdown' => "# Preis\n\nPreis 100 EUR netto.\n"], $owner);
        $docId = $r->data['document']['id'];
        $blocks = $r->data['document']['blocks'];
        $a = ['document_id' => $docId];

        // Thread am Dokument + am Block mit Textstelle
        $t1 = $this->tool('CreateCommentDocsTool', $a + ['body' => 'Gesamteindruck gut.'], $agent);
        $this->assertTrue($t1->success, json_encode($t1));
        $t2 = $this->tool('CreateCommentDocsTool', $a + ['body' => 'Bitte 120 EUR.', 'block_id' => $blocks[1]['block_id'], 'anchor_text' => '100 EUR'], $agent);
        $this->assertTrue($t2->success, json_encode($t2));
        $tid = $t2->data['comment']['id'];
        $this->assertTrue($t2->data['comment']['block_exists']);
        // Validierung
        $this->assertSame('VALIDATION_ERROR', $this->tool('CreateCommentDocsTool', $a + ['body' => 'x', 'block_id' => $blocks[1]['block_id'], 'anchor_text' => 'gibt es nicht'], $agent)->errorCode);
        $this->assertSame('VALIDATION_ERROR', $this->tool('CreateCommentDocsTool', $a + ['body' => 'x', 'block_id' => 'NOPE'], $agent)->errorCode);
        $this->assertSame('VALIDATION_ERROR', $this->tool('CreateCommentDocsTool', $a + ['body' => '  '], $agent)->errorCode);

        // Ersteller wurde benachrichtigt (2 Threads), der Autor selbst nicht
        $this->assertSame(2, DB::table('notifications_notices')->where('user_id', $d['user']->id)->count());
        $this->assertSame(0, DB::table('notifications_notices')->where('user_id', $d['other']->id)->count());

        // Antwort des Erstellers
        $r = $this->tool('CreateCommentDocsTool', $a + ['body' => 'Mache ich.', 'parent_id' => $tid], $owner);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertSame(1, DB::table('notifications_notices')->where('user_id', $d['other']->id)->count(), 'Thread-Autor benachrichtigt');

        // Per MCP lesbar
        $r = $this->tool('ListCommentsDocsTool', $a + ['state' => 'open'], $agent);
        $this->assertCount(2, $r->data['threads']);
        $this->assertSame(2, $r->data['open']);
        $th = collect($r->data['threads'])->firstWhere('id', $tid);
        $this->assertCount(1, $th['replies']);
        $this->assertSame('100 EUR', $th['anchor_text']);

        // Agent ändert gezielt den Block und verweist auf den Thread
        $r = $this->tool('BatchDocsTool', $a + ['if_version' => $r->data['version'], 'comment_id' => $tid, 'reply' => 'Angepasst.', 'resolve' => true,
            'operations' => [['op' => 'update_text', 'block_id' => $blocks[1]['block_id'], 'content' => 'Preis 120 EUR netto.']]], $agent);
        $this->assertTrue($r->success, json_encode($r));
        $newVersion = $r->data['document']['version'];
        $r = $this->tool('ListCommentsDocsTool', $a, $owner);
        $th = collect($r->data['threads'])->firstWhere('id', $tid);
        $this->assertTrue($th['resolved']);
        $last = end($th['replies']);
        $this->assertSame($newVersion, $last['doc_version']);
        $this->assertSame([$blocks[1]['block_id']], $last['refs']['changed_block_ids']);
        $this->assertStringContainsString('Angepasst.', $last['body']);
        $this->assertSame(1, $this->tool('ListCommentsDocsTool', $a + ['state' => 'open'], $owner)->data['open']);

        // Falscher Thread im Batch: nichts geändert
        $v = $this->tool('ListDocsTool', $a, $owner)->data['document'];
        $r = $this->tool('BatchDocsTool', $a + ['if_version' => $v['version'], 'comment_id' => 99999, 'operations' => [['op' => 'delete', 'block_id' => $blocks[0]['block_id']]]], $owner);
        $this->assertSame('VALIDATION_ERROR', $r->errorCode);
        $this->assertCount(2, $this->tool('ListDocsTool', $a, $owner)->data['document']['blocks']);

        // Wieder öffnen, eigene Kommentare ändern/löschen, fremde nicht
        $r = $this->tool('UpdateCommentDocsTool', $a + ['comment_id' => $tid, 'resolved' => false], $owner);
        $this->assertFalse($r->data['comment']['resolved']);
        $this->assertSame('VALIDATION_ERROR', $this->tool('UpdateCommentDocsTool', $a + ['comment_id' => $tid, 'body' => 'hijack'], $owner)->errorCode);
        $this->assertTrue($this->tool('UpdateCommentDocsTool', $a + ['comment_id' => $tid, 'body' => 'Bitte 120 EUR netto.'], $agent)->success);
        $this->assertSame('ACCESS_DENIED', $this->tool('DeleteCommentDocsTool', $a + ['comment_id' => $tid], $owner)->errorCode);
        $this->assertTrue($this->tool('DeleteCommentDocsTool', $a + ['comment_id' => $tid], $agent)->success);
        $this->assertSame(0, Comment::where('parent_id', $tid)->count(), 'Antworten gehen mit dem Thread');

        // Dokument-Sicht: offene Kommentare
        $this->assertSame(1, $this->tool('ListDocsTool', $a, $owner)->data['document']['open_comments']);

        // Block gelöscht -> Anker bleibt, block_exists=false
        $t3 = $this->tool('CreateCommentDocsTool', $a + ['body' => 'Titel?', 'block_id' => $blocks[0]['block_id']], $agent)->data['comment']['id'];
        $v = $this->tool('ListDocsTool', $a, $owner)->data['document'];
        $this->tool('BatchDocsTool', $a + ['if_version' => $v['version'], 'operations' => [['op' => 'delete', 'block_id' => $blocks[0]['block_id']]]], $owner);
        $th = collect($this->tool('ListCommentsDocsTool', $a, $owner)->data['threads'])->firstWhere('id', $t3);
        $this->assertFalse($th['block_exists']);
    }
}
