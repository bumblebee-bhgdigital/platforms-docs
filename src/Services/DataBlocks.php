<?php

namespace Platform\Docs\Services;

use Illuminate\Database\Eloquent\Relations\Relation;
use Platform\Docs\Enums\BlockType;

/**
 * Datenblöcke: Tabelle (Markdown -> Zeilen/Spalten), Diagramm, Datum, Erwähnung, Verweis.
 * content der Typen chart|date|mention|reference ist JSON; normalize() validiert und kanonisiert.
 */
class DataBlocks
{
    public const CHART_KINDS = ['bar', 'line'];

    /** @return array<string,mixed> */
    public static function decode(?string $content): array
    {
        $d = json_decode((string) $content, true);

        return is_array($d) ? $d : [];
    }

    /**
     * @throws \InvalidArgumentException bei ungültigem Inhalt
     */
    public static function normalize(BlockType $type, string $content): string
    {
        if (! $type->isData()) {
            return $content;
        }
        $d = json_decode($content, true);
        if (! is_array($d)) {
            throw new \InvalidArgumentException($type->value.'-Block: content muss ein JSON-Objekt sein.');
        }
        $out = match ($type) {
            BlockType::CHART => self::chart($d),
            BlockType::DATE => self::date($d),
            BlockType::MENTION => self::mention($d),
            default => self::reference($d),
        };

        return json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function chart(array $d): array
    {
        $kind = $d['kind'] ?? null;
        if (! in_array($kind, self::CHART_KINDS, true)) {
            throw new \InvalidArgumentException('chart: kind muss '.implode('|', self::CHART_KINDS).' sein.');
        }
        $labels = $d['labels'] ?? null;
        if (! is_array($labels) || $labels === []) {
            throw new \InvalidArgumentException('chart: labels (Liste) erforderlich.');
        }
        $labels = array_map('strval', array_values($labels));
        $series = [];
        foreach (is_array($d['series'] ?? null) ? $d['series'] : [] as $s) {
            $values = $s['values'] ?? null;
            if (! is_array($values) || count($values) !== count($labels) || array_filter($values, fn ($v) => ! is_numeric($v))) {
                throw new \InvalidArgumentException('chart: jede Serie braucht numerische values passend zu labels.');
            }
            $series[] = ['name' => (string) ($s['name'] ?? ''), 'values' => array_map(fn ($v) => $v + 0, array_values($values))];
        }
        if ($series === []) {
            throw new \InvalidArgumentException('chart: mindestens eine Serie erforderlich.');
        }

        return array_filter(['kind' => $kind, 'title' => isset($d['title']) ? (string) $d['title'] : null, 'labels' => $labels, 'series' => $series], fn ($v) => $v !== null);
    }

    private static function date(array $d): array
    {
        $date = (string) ($d['date'] ?? '');
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (! $dt || $dt->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException('date: date im Format YYYY-MM-DD erforderlich.');
        }

        return array_filter(['date' => $date, 'label' => isset($d['label']) ? (string) $d['label'] : null], fn ($v) => $v !== null);
    }

    private static function mention(array $d): array
    {
        $kind = $d['kind'] ?? null;
        if (! in_array($kind, ['user', 'agent'], true) || (int) ($d['id'] ?? 0) <= 0) {
            throw new \InvalidArgumentException('mention: kind (user|agent) und id (> 0) erforderlich.');
        }

        return array_filter(['kind' => $kind, 'id' => (int) $d['id'], 'label' => isset($d['label']) ? (string) $d['label'] : null], fn ($v) => $v !== null);
    }

    private static function reference(array $d): array
    {
        $type = trim((string) ($d['type'] ?? ''));
        if (! preg_match('/^[a-z0-9_.\\\\-]{2,100}$/i', $type) || (int) ($d['id'] ?? 0) <= 0) {
            throw new \InvalidArgumentException('reference: type (Morph-Alias, z. B. planner_project) und id (> 0) erforderlich.');
        }

        return array_filter(['type' => $type, 'id' => (int) $d['id'], 'title' => isset($d['title']) ? (string) $d['title'] : null], fn ($v) => $v !== null);
    }

    /** Live-Titel des verwiesenen Objekts; Fallback: gespeicherter Titel, sonst "type #id". */
    public static function resolveTitle(array $d): string
    {
        $fallback = (string) ($d['title'] ?? (($d['type'] ?? '?').' #'.($d['id'] ?? '?')));
        try {
            $class = Relation::getMorphedModel((string) ($d['type'] ?? ''));
            $model = $class ? $class::query()->find($d['id'] ?? 0) : null;
            $live = $model ? ($model->title ?? $model->name ?? null) : null;

            return $live !== null && trim((string) $live) !== '' ? (string) $live : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /** Tabelle als Zeilen: erste Zeile = Kopf, Trennzeile entfällt. @return array<int,array<int,string>> */
    public static function tableRows(string $markdown): array
    {
        $rows = [];
        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            if (trim($line) === '' || preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $line)) {
                continue;
            }
            $rows[] = DocumentLinter::cells($line);
        }

        return $rows;
    }

    /** Lesbare Darstellung (Markdown-Export/Vorschau). */
    public static function toMarkdown(BlockType $type, string $content): string
    {
        $d = self::decode($content);
        switch ($type) {
            case BlockType::CHART:
                $labels = $d['labels'] ?? [];
                $head = '| '.implode(' | ', array_merge([$d['title'] ?? ($d['kind'] ?? 'chart')], array_map(fn ($s) => $s['name'] ?? '', $d['series'] ?? []))).' |';
                $lines = [$head, '|'.str_repeat(' --- |', 1 + count($d['series'] ?? []))];
                foreach ($labels as $i => $l) {
                    $lines[] = '| '.implode(' | ', array_merge([$l], array_map(fn ($s) => (string) ($s['values'][$i] ?? ''), $d['series'] ?? []))).' |';
                }

                return implode("\n", $lines);
            case BlockType::DATE:
                $dt = isset($d['date']) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $d['date']) : false;

                return trim(($d['label'] ?? '').' '.($dt ? $dt->format('d.m.Y') : '')) ;
            case BlockType::MENTION:
                return '@'.($d['label'] ?? (($d['kind'] ?? '?').'-'.($d['id'] ?? '?')));
            default:
                return self::resolveTitle($d);
        }
    }
}
