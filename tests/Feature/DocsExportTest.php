<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Platform\Core\Contracts\ToolContext;
use Tests\TestCase;

/** Export als PDF, Word und Markdown (Tool). */
class DocsExportTest extends TestCase
{
    use DocsTestHarness;

    public function test_export_pdf_docx_markdown(): void
    {
        $this->bootDocs();
        $d = $this->seedUsers();
        $ctx = new ToolContext($d['user'], $d['team']);
        $md = "# Ziel\n\nText mit **fett**.\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n- eins\n- zwei\n";
        $id = $this->tool('CreateDocsTool', ['title' => 'Angebot', 'markdown' => $md], $ctx)->data['document']['id'];

        $r = $this->tool('ExportDocsTool', ['document_id' => $id, 'format' => 'pdf'], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $this->assertSame('angebot.pdf', $r->data['filename']);
        $this->assertStringStartsWith('%PDF', base64_decode($r->data['content_base64']));

        $r = $this->tool('ExportDocsTool', ['document_id' => $id, 'format' => 'docx'], $ctx);
        $this->assertTrue($r->success, json_encode($r));
        $tmp = tempnam(sys_get_temp_dir(), 'dx');
        file_put_contents($tmp, base64_decode($r->data['content_base64']));
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $xml = $zip->getFromName('word/document.xml');
        $this->assertNotFalse($zip->getFromName('word/footer1.xml'));
        $zip->close();
        @unlink($tmp);
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<w:tbl>', $xml);
        $this->assertStringContainsString('w:val="Heading1"', $xml);

        $r = $this->tool('ExportDocsTool', ['document_id' => $id, 'format' => 'odt'], $ctx);
        $this->assertFalse($r->success);
    }
}
