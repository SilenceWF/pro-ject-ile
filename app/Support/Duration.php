<?php

namespace App\Support;

/** Durations as people type them ("1:30", "1.5", "1,5", "90m", "2h", "1h 15m") and as h:mm. */
class Duration
{
    /** Minutes, or null when the text is not a duration. */
    public static function parse(mixed $text): ?int
    {
        $s = mb_strtolower(trim((string) $text));
        $s = str_replace([' ', 'ω', 'λ'], ['', 'h', 'm'], $s);
        if ($s === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2}):([0-5]\d)$/', $s, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        if (preg_match('/^(?:(\d+(?:[.,]\d+)?)h)?(?:(\d+)m)?$/', $s, $m) && ($m[1] ?? '').($m[2] ?? '') !== '') {
            return (int) round((float) str_replace(',', '.', $m[1] ?: '0') * 60) + (int) ($m[2] ?? 0);
        }
        if (preg_match('/^\d+(?:[.,]\d+)?$/', $s)) {
            return (int) round((float) str_replace(',', '.', $s) * 60);
        }

        return null;
    }

    public static function format(?int $minutes, bool $blank = false): string
    {
        if (! $minutes) {
            return $blank ? '' : '0:00';
        }

        return intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
