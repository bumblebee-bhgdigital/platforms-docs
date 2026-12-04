<?php

namespace Platform\Docs\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;
use Platform\Docs\Enums\BlockType;
use Platform\Docs\Models\Document;

/**
 * Export eines Dokuments als Markdown, PDF (BHG-Layout: Logo, Fußzeile, Seitenzahlen) und Word (.docx).
 */
class DocumentExporter
{
    public const FORMATS = ['markdown', 'pdf', 'docx'];

    private const MIME = [
        'markdown' => 'text/markdown; charset=UTF-8',
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    private const EXT = ['markdown' => 'md', 'pdf' => 'pdf', 'docx' => 'docx'];

    /** @return array{content: string, mime: string, filename: string} */
    public function export(Document $doc, string $format, bool $includeTitle = true): array
    {
        $content = match ($format) {
            'markdown' => $this->markdown($doc, $includeTitle),
            'pdf' => $this->pdf($doc),
            'docx' => $this->docx($doc),
            default => throw new \InvalidArgumentException('Unbekanntes Format: '.$format),
        };
        $slug = Str::slug($doc->title) ?: 'dokument';

        return ['content' => $content, 'mime' => self::MIME[$format], 'filename' => $slug.'.'.self::EXT[$format]];
    }

    /** @return array<int, array{type: BlockType|string, content: ?string}> */
    private function blocks(Document $doc): array
    {
        return $doc->blocks()->get()->map(fn ($b) => ['type' => $b->type, 'content' => $b->content])->all();
    }

    public function markdown(Document $doc, bool $includeTitle = true): string
    {
        return MarkdownBlocks::renderDocument($doc->title, $this->blocks($doc), $includeTitle);
    }

    public function html(Document $doc): string
    {
        $body = MarkdownBlocks::render($this->blocks($doc));
        $html = Str::markdown($body, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $logo = $this->logoDataUri();

        return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>'.e($doc->title).'</title><style>'
            .'@page { margin: 70px 60px 70px 60px; }'
            .'body { font-family: DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.5; color: #1f2937; }'
            .'.logo { text-align: right; margin-bottom: 16px; } .logo img { max-height: 48px; }'
            .'h1 { font-size: 22px; } h2 { font-size: 17px; } h3 { font-size: 14px; }'
            .'table { border-collapse: collapse; width: 100%; margin: 8px 0; } th, td { border: 1px solid #9ca3af; padding: 4px 6px; text-align: left; } th { background: #f3f4f6; }'
            .'pre { background: #f3f4f6; padding: 8px; white-space: pre-wrap; } blockquote { border-left: 3px solid #9ca3af; margin-left: 0; padding-left: 10px; color: #4b5563; }'
            .'</style></head><body>'
            .($logo ? '<div class="logo"><img src="'.$logo.'" alt="Logo"></div>' : '')
            .'<h1>'.e($doc->title).'</h1>'.$html.'</body></html>';
    }

    public function pdf(Document $doc): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->html($doc), 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $w = $canvas->get_width();
        $h = $canvas->get_height();
        $footer = (string) config('docs.export.footer', 'BHG Digital');
        $left = $footer.' · '.$doc->title;
        $canvas->page_text(60, $h - 40, $left, $font, 8, [0.4, 0.4, 0.4]);
        $canvas->page_text($w - 130, $h - 40, 'Seite {PAGE_NUM} von {PAGE_COUNT}', $font, 8, [0.4, 0.4, 0.4]);

        return $dompdf->output();
    }

    private function logoDataUri(): ?string
    {
        $path = config('docs.export.logo') ?: (function_exists('public_path') ? public_path('logo.png') : null);
        if (! $path || ! is_file($path)) {
            return null;
        }
        $mime = str_ends_with(strtolower($path), '.svg') ? 'image/svg+xml' : (str_ends_with(strtolower($path), '.jpg') ? 'image/jpeg' : 'image/png');

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }

    // ---- Word (.docx) ----

    public function docx(Document $doc): string
    {
        $body = '<w:p><w:pPr><w:pStyle w:val="Title"/></w:pPr>'.$this->runs($doc->title).'</w:p>';
        foreach ($this->blocks($doc) as $b) {
            $type = $b['type'] instanceof BlockType ? $b['type'] : BlockType::from($b['type']);
            $body .= $this->blockXml($type, (string) ($b['content'] ?? ''));
        }
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document '.$ns.'><w:body>'.$body
            .'<w:sectPr><w:footerReference w:type="default" r:id="rId2"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1417" w:right="1417" w:bottom="1417" w:left="1417" w:header="708" w:footer="708" w:gutter="0"/></w:sectPr></w:body></w:document>';

        $footerText = $this->esc((string) config('docs.export.footer', 'BHG Digital'));
        $footer = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr '.$ns.'><w:p><w:pPr><w:pStyle w:val="Footer"/><w:jc w:val="right"/></w:pPr>'
            .'<w:r><w:t xml:space="preserve">'.$footerText.' · Seite </w:t></w:r>'
            .'<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> PAGE </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>'
            .'<w:r><w:t xml:space="preserve"> von </w:t></w:r>'
            .'<w:r><w:fldChar w:fldCharType="begin"/></w:r><w:r><w:instrText xml:space="preserve"> NUMPAGES </w:instrText></w:r><w:r><w:fldChar w:fldCharType="separate"/></w:r><w:r><w:t>1</w:t></w:r><w:r><w:fldChar w:fldCharType="end"/></w:r>'
            .'</w:p></w:ftr>';

        $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120"/></w:pPr></w:pPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="44"/></w:rPr></w:style>'
            .$this->headingStyles()
            .'<w:style w:type="paragraph" w:styleId="Footer"><w:name w:val="footer"/><w:basedOn w:val="Normal"/><w:rPr><w:sz w:val="16"/><w:color w:val="666666"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Code"><w:name w:val="Code"/><w:basedOn w:val="Normal"/><w:pPr><w:shd w:val="clear" w:color="auto" w:fill="F3F4F6"/></w:pPr><w:rPr><w:rFonts w:ascii="Courier New" w:hAnsi="Courier New"/><w:sz w:val="20"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Quote"><w:name w:val="Quote"/><w:basedOn w:val="Normal"/><w:pPr><w:ind w:left="567"/></w:pPr><w:rPr><w:i/></w:rPr></w:style>'
            .'<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:tblPr><w:tblBorders>'
            .implode('', array_map(fn ($s) => '<w:'.$s.' w:val="single" w:sz="4" w:space="0" w:color="999999"/>', ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']))
            .'</w:tblBorders></w:tblPr></w:style></w:styles>';

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
            'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/></Relationships>',
            'word/document.xml' => $document,
            'word/styles.xml' => $styles,
            'word/footer1.xml' => $footer,
        ];

        $tmp = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        foreach ($files as $name => $xml) {
            $zip->addFromString($name, $xml);
        }
        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    private function headingStyles(): string
    {
        $out = '';
        foreach ([1 => 32, 2 => 28, 3 => 26, 4 => 24, 5 => 22, 6 => 22] as $n => $size) {
            $out .= '<w:style w:type="paragraph" w:styleId="Heading'.$n.'"><w:name w:val="heading '.$n.'"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="240" w:after="80"/><w:outlineLvl w:val="'.($n - 1).'"/></w:pPr><w:rPr><w:b/><w:sz w:val="'.$size.'"/></w:rPr></w:style>';
        }

        return $out;
    }

    private function blockXml(BlockType $type, string $content): string
    {
        switch ($type) {
            case BlockType::HEADING:
                preg_match('/^(#{1,6})\s*(.*)$/s', trim($content), $m);

                return '<w:p><w:pPr><w:pStyle w:val="Heading'.max(1, strlen($m[1] ?? '#')).'"/></w:pPr>'.$this->runs($m[2] ?? $content).'</w:p>';
            case BlockType::DIVIDER:
                return '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="1" w:color="999999"/></w:pBdr></w:pPr></w:p>';
            case BlockType::PENDING:
                return '<w:p>'.$this->runs('['.$content.']', true).'</w:p>';
            case BlockType::CODE:
                $lines = preg_split('/\R/', $content) ?: [];
                if ($lines && str_starts_with($lines[0], '```')) {
                    array_shift($lines);
                }
                if ($lines && str_starts_with(end($lines), '```')) {
                    array_pop($lines);
                }

                return implode('', array_map(fn ($l) => '<w:p><w:pPr><w:pStyle w:val="Code"/></w:pPr><w:r><w:t xml:space="preserve">'.$this->esc($l).'</w:t></w:r></w:p>', $lines));
            case BlockType::QUOTE:
                $text = implode(' ', array_map(fn ($l) => ltrim(preg_replace('/^\s*>\s?/', '', $l)), preg_split('/\R/', $content) ?: []));

                return '<w:p><w:pPr><w:pStyle w:val="Quote"/></w:pPr>'.$this->runs($text).'</w:p>';
            case BlockType::LIST:
                $out = '';
                foreach (preg_split('/\R/', $content) ?: [] as $line) {
                    if (trim($line) === '') {
                        continue;
                    }
                    preg_match('/^(\s*)(?:[-*+]|(\d+)\.)\s+(.*)$/', $line, $m);
                    $indent = 360 + (int) (strlen($m[1] ?? '') / 2) * 360;
                    $marker = ($m[2] ?? '') !== '' ? $m[2].'.' : '•';
                    $out .= '<w:p><w:pPr><w:ind w:left="'.($indent + 360).'" w:hanging="360"/></w:pPr><w:r><w:t xml:space="preserve">'.$marker."</w:t></w:r><w:r><w:tab/></w:r>".$this->runs($m[3] ?? trim($line)).'</w:p>';
                }

                return $out;
            case BlockType::TABLE:
                return $this->tableXml($content);
            case BlockType::CHART:
                return $this->tableXml(DataBlocks::toMarkdown($type, $content));
            case BlockType::DATE:
            case BlockType::MENTION:
            case BlockType::REFERENCE:
                return '<w:p>'.$this->runs(DataBlocks::toMarkdown($type, $content)).'</w:p>';
            default:
                $text = implode(' ', array_map('trim', preg_split('/\R/', $content) ?: []));

                return '<w:p>'.$this->runs($text).'</w:p>';
        }
    }

    private function tableXml(string $content): string
    {
        $rows = [];
        foreach (preg_split('/\R/', trim($content)) ?: [] as $i => $line) {
            if ($i === 1) {
                continue; // Trennzeile
            }
            $cells = explode('|', trim(trim($line), '|'));
            $rows[] = array_map('trim', $cells);
        }
        $xml = '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="5000" w:type="pct"/></w:tblPr>';
        foreach ($rows as $r => $cells) {
            $xml .= '<w:tr>';
            foreach ($cells as $cell) {
                $xml .= '<w:tc><w:p>'.$this->runs($cell, false, $r === 0).'</w:p></w:tc>';
            }
            $xml .= '</w:tr>';
        }

        return $xml.'</w:tbl><w:p/>';
    }

    /** Inline-Markdown (**fett**, *kursiv*, `code`) zu Runs. */
    private function runs(string $text, bool $italic = false, bool $bold = false): string
    {
        $parts = preg_split('/(\*\*[^*]+\*\*|\*[^*]+\*|`[^`]+`)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $out = '';
        foreach ($parts as $p) {
            $b = $bold;
            $i = $italic;
            $code = false;
            if (preg_match('/^\*\*(.+)\*\*$/s', $p, $m)) {
                $b = true;
                $p = $m[1];
            } elseif (preg_match('/^\*(.+)\*$/s', $p, $m)) {
                $i = true;
                $p = $m[1];
            } elseif (preg_match('/^`(.+)`$/s', $p, $m)) {
                $code = true;
                $p = $m[1];
            }
            $rpr = ($b ? '<w:b/>' : '').($i ? '<w:i/>' : '').($code ? '<w:rFonts w:ascii="Courier New" w:hAnsi="Courier New"/>' : '');
            $out .= '<w:r>'.($rpr !== '' ? '<w:rPr>'.$rpr.'</w:rPr>' : '').'<w:t xml:space="preserve">'.$this->esc($p).'</w:t></w:r>';
        }

        return $out;
    }

    private function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
