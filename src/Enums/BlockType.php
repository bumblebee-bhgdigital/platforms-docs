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
    /** Platzhalter: content = Absicht (intent), wird später durch Blöcke ersetzt. */
    case PENDING = 'pending';
}
