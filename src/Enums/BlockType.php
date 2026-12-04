<?php

namespace Platform\Docs\Enums;

enum BlockType: string
{
    case HEADING = 'heading';
    case PARAGRAPH = 'paragraph';
    case LIST = 'list';
    case CODE = 'code';
    case QUOTE = 'quote';
    case DIVIDER = 'divider';
    case TABLE = 'table';
    /** Datenblöcke: content = JSON (siehe DataBlocks). */
    case CHART = 'chart';
    case DATE = 'date';
    case MENTION = 'mention';
    case REFERENCE = 'reference';
    /** Platzhalter: content = Absicht (intent), wird später durch Blöcke ersetzt. */
    case PENDING = 'pending';

    /** Blocktypen mit JSON-Inhalt. */
    public function isData(): bool
    {
        return in_array($this, [self::CHART, self::DATE, self::MENTION, self::REFERENCE], true);
    }
}
