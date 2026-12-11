<?php

namespace Platform\Docs\Enums;

enum DocumentStatus: string
{
    case DRAFT = 'draft';
    case DONE = 'done';
    case ARCHIVED = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Entwurf',
            self::DONE => 'Fertig',
            self::ARCHIVED => 'Archiviert',
        };
    }

    /** nx-badge-Variante (bedeutungstragende Farbe). */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::DRAFT => 'warning',
            self::DONE => 'success',
            self::ARCHIVED => 'neutral',
        };
    }
}
