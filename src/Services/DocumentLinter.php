<?php

namespace Platform\Docs\Services;

use Platform\Docs\Enums\BlockType;
use Platform\Docs\Models\Document;

/**
 * Prüfung eines Dokuments (Gegenstück zu slides.preview.GET): Struktur- und Inhaltsprobleme,
 * Gliederung und Kennzahlen. Reine Lesefunktion.
 */
class DocumentLinter
{
    public const LONG_PARAGRAPH = 1500;

    /**
     * @return array{summary: array<string,int>, issues: array<int,array<string,mixed>>, outline: array<int,array<string,mixed>>}
     */
    public function inspect(Document $doc): array
    {
        $blocks = $doc->blocks()->get();
        $issues = [];
        $outline = [];
        $words = 0;
        $placeholders = 0;
        $prevLevel = 0;
        $add = function (string $level, string $code, ?string $blockId, string $message) use (&$issues) {
            $issues[] = ['level' => $level, 'code' => $code, 'block_id' => $blockId, 'message' => $message];
        };

        if ($blocks->isEmpty()) {
            $add('error', 'empty_document', null, 'Das Dokument hat keine Blöcke.');
        }

        foreach ($blocks as $b) {
            $text = trim((string) $b->content);
            if ($b->type !== BlockType::PENDING && $b->type !== BlockType::DIVIDER) {
                $words += str_word_count(strip_tags($text), 0, 'äöüÄÖÜß0123456789');
            }
            switch ($b->type) {
                case BlockType::PENDING:
                    $placeholders++;
                    $add($doc->status->value === 'done' ? 'error' : 'warning', 'pending', $b->block_id, 'Offener Platzhalter: '.$text);
                    break;
                case BlockType::HEADING:
                    if (! preg_match('/^(#{1,6})\s*(.*)$/s', $text, $m)) {
                        $add('warning', 'heading_syntax', $b->block_id, 'Überschrift ohne führende # (Markdown).');
                        break;
                    }
                    $level = strlen($m[1]);
                    $label = trim($m[2]);
                    if ($label === '') {
                        $add('error', 'empty_heading', $b->block_id, 'Überschrift ohne Text.');
                    }
                    if ($prevLevel > 0 && $level > $prevLevel + 1) {
                        $add('warning', 'heading_skip', $b->block_id, "Überschriftenebene springt von H{$prevLevel} auf H{$level}.");
                    }
                    $prevLevel = $level;
                    $outline[] = ['block_id' => $b->block_id, 'level' => $level, 'text' => $label];
                    break;
                case BlockType::TABLE:
                    $cols = array_map(fn ($line) => count(self::cells($line)), array_values(array_filter(preg_split('/\R/', $text) ?: [], fn ($l) => trim($l) !== '')));
                    if ($cols !== [] && count(array_unique($cols)) > 1) {
                        $add('error', 'table_columns', $b->block_id, 'Tabellenzeilen haben unterschiedlich viele Spalten ('.implode('/', array_unique($cols)).').');
                    }
                    break;
                case BlockType::DIVIDER:
                    break;
                default:
                    if ($text === '') {
                        $add('warning', 'empty_block', $b->block_id, 'Leerer '.$b->type->value.'-Block.');
                    } elseif ($b->type === BlockType::PARAGRAPH && mb_strlen($text) > self::LONG_PARAGRAPH) {
                        $add('warning', 'long_paragraph', $b->block_id, 'Sehr langer Absatz ('.mb_strlen($text).' Zeichen) – in Absätze oder Liste teilen.');
                    }
            }
        }

        if ($blocks->count() > 3 && $outline === []) {
            $add('warning', 'no_heading', null, 'Dokument ohne Überschriften – Gliederung fehlt.');
        }

        $errors = count(array_filter($issues, fn ($i) => $i['level'] === 'error'));

        return [
            'summary' => [
                'blocks' => $blocks->count(),
                'words' => $words,
                'headings' => count($outline),
                'placeholders' => $placeholders,
                'errors' => $errors,
                'warnings' => count($issues) - $errors,
            ],
            'issues' => $issues,
            'outline' => $outline,
        ];
    }

    /** @return array<int,string> */
    public static function cells(string $line): array
    {
        $line = trim($line);
        $line = preg_replace('/^\||\|$/', '', $line) ?? $line;

        return array_map('trim', explode('|', $line));
    }
}
