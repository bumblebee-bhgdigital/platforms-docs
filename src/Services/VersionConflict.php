<?php

namespace Platform\Docs\Services;

/** Batch setzte auf einer veralteten Version auf; trägt den aktuellen Stand. */
class VersionConflict extends \RuntimeException
{
    /** @param array<int, array{block_id: string, type: string, content: ?string, position: int}> $blocks */
    public function __construct(public readonly int $currentVersion, public readonly array $blocks)
    {
        parent::__construct("Versionskonflikt: aktuelle Version ist {$currentVersion}.");
    }
}
