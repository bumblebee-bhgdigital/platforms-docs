<?php

namespace Platform\Docs\Services;

use Illuminate\Support\Str;
use Platform\Docs\Enums\BlockType;

/** Aufbereitung von Blöcken für die Leseansicht (reine Funktionen): sicheres HTML und Inhaltsverzeichnis. */
class DocumentReader
{
    /** Markdown-Inhalt eines Textblocks als sicheres HTML (HTML-Eingaben werden maskiert). */
    public static function html(BlockType $type, ?string $content): string
    {
        $content = (string) $content;
        if ($type === BlockType::HEADING) {
            return self::heading($content)['html'];
        }
        if ($type === BlockType::DIVIDER) {
            return '<hr>';
        }

        return Str::markdown($content, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /** @return array{level:int,text:string,html:string} */
    public static function heading(string $content): array
    {
        preg_match('/^(#{1,6})\s+(.*)$/', trim($content), $m);
        $level = isset($m[1]) ? strlen($m[1]) : 1;
        $text = trim($m[2] ?? $content);

        return ['level' => $level, 'text' => $text, 'html' => '<h'.$level.'>'.e($text).'</h'.$level.'>'];
    }

    /**
     * Inhaltsverzeichnis aus den Überschriften-Blöcken.
     *
     * @param iterable<\Platform\Docs\Models\Block> $blocks
     * @return array<int, array{block_id:string,level:int,text:string}>
     */
    public static function toc(iterable $blocks): array
    {
        $toc = [];
        foreach ($blocks as $block) {
            if ($block->type === BlockType::HEADING) {
                $h = self::heading((string) $block->content);
                if ($h['text'] !== '') {
                    $toc[] = ['block_id' => $block->block_id, 'level' => $h['level'], 'text' => $h['text']];
                }
            }
        }

        return $toc;
    }
}
