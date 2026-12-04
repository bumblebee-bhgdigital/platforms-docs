<?php

namespace Platform\Docs\Services;

use Platform\Docs\Enums\BlockType;

/**
 * Markdown <-> Block-Liste (reine Funktionen, ohne DB).
 * Block = ['type' => BlockType, 'content' => string]. Verlustfrei für die
 * unterstützten Typen: heading, paragraph, list, code, quote, divider, table.
 */
class MarkdownBlocks
{
    /** @return array<int, array{type: BlockType, content: string}> */
    public static function parse(string $markdown): array
    {
        $lines = preg_split('/\R/', rtrim($markdown, "\r\n")) ?: [];
        $blocks = [];
        $buf = [];
        $flush = function () use (&$buf, &$blocks) {
            if ($buf === []) {
                return;
            }
            $blocks[] = self::classify($buf);
            $buf = [];
        };

        for ($i = 0, $n = count($lines); $i < $n; $i++) {
            $line = $lines[$i];
            if (str_starts_with($line, '```')) {
                $flush();
                $code = [$line];
                for ($i++; $i < $n; $i++) {
                    $code[] = $lines[$i];
                    if (str_starts_with($lines[$i], '```')) {
                        break;
                    }
                }
                $blocks[] = ['type' => BlockType::CODE, 'content' => implode("\n", $code)];
                continue;
            }
            if (trim($line) === '') {
                $flush();
                continue;
            }
            if (preg_match('/^<!-- pending: (.*) -->$/', trim($line), $m)) {
                $flush();
                $blocks[] = ['type' => BlockType::PENDING, 'content' => $m[1]];
                continue;
            }
            if (preg_match('/^#{1,6} /', $line)) {
                $flush();
                $blocks[] = ['type' => BlockType::HEADING, 'content' => $line];
                continue;
            }
            if (preg_match('/^(---|\*\*\*|___)$/', trim($line))) {
                $flush();
                $blocks[] = ['type' => BlockType::DIVIDER, 'content' => '---'];
                continue;
            }
            $buf[] = $line;
        }
        $flush();

        return $blocks;
    }

    /** @param iterable<array{type: BlockType|string, content: ?string}> $blocks */
    public static function render(iterable $blocks): string
    {
        $out = [];
        foreach ($blocks as $b) {
            if (isset($b['tab'])) {
                // Tab-Grenze beim Export ganzer Dokumente mit mehreren Tabs
                $out[] = '<!-- tab: '.str_replace(["\r", "\n"], ' ', (string) $b['tab']).' -->';
                continue;
            }
            $type = $b['type'] instanceof BlockType ? $b['type'] : BlockType::from($b['type']);
            $out[] = match ($type) {
                BlockType::DIVIDER => '---',
                BlockType::PENDING => '<!-- pending: '.str_replace(["\r", "\n"], ' ', (string) ($b['content'] ?? '')).' -->',
                BlockType::CHART, BlockType::DATE, BlockType::MENTION, BlockType::REFERENCE => DataBlocks::toMarkdown($type, (string) ($b['content'] ?? '')),
                default => (string) ($b['content'] ?? ''),
            };
        }

        return $out === [] ? '' : implode("\n\n", $out)."\n";
    }

    /**
     * Export eines ganzen Dokuments: Titel als H1 voran (außer include_title=false).
     *
     * @param iterable<array{type: BlockType|string, content: ?string}> $blocks
     */
    public static function renderDocument(string $title, iterable $blocks, bool $includeTitle = true): string
    {
        $body = self::render($blocks);
        $title = trim(str_replace(["\r", "\n"], ' ', $title));
        if (! $includeTitle || $title === '') {
            return $body;
        }

        return '# '.$title."\n".($body === '' ? '' : "\n".$body);
    }

    /** @param array<int, string> $lines */
    private static function classify(array $lines): array
    {
        $text = implode("\n", $lines);
        $type = BlockType::PARAGRAPH;
        if (preg_match('/^(\s*([-*+]|\d+\.) )/', $lines[0])) {
            $type = BlockType::LIST;
        } elseif (count($lines) >= 2 && str_starts_with(ltrim($lines[0]), '|') && preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $lines[1])) {
            $type = BlockType::TABLE;
        } elseif (str_starts_with($lines[0], '>')) {
            $type = BlockType::QUOTE;
        }

        return ['type' => $type, 'content' => $text];
    }
}
