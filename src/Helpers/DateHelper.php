<?php

declare(strict_types=1);

namespace AtomExtensions\Helpers;

/**
 * Date Helper - Provides date formatting helper functions
 *
 * Renamed from QubitHelper to remove legacy naming dependency.
 */
class DateHelper
{
    /**
     * Render date with start/end range
     *
     * Replaces: Qubit::renderDateStartEnd($date, $start, $end)
     */
    public static function renderDateStartEnd(?string $date, ?string $startDate, ?string $endDate): string
    {
        if (!empty($date)) {
            return $date;
        }

        if (empty($startDate) && empty($endDate)) {
            return '';
        }

        if ($startDate === $endDate || empty($endDate)) {
            return self::formatDate($startDate);
        }

        if (empty($startDate)) {
            return self::formatDate($endDate);
        }

        return self::formatDate($startDate) . ' - ' . self::formatDate($endDate);
    }

    /**
     * Format a date string
     */
    private static function formatDate(?string $date): string
    {
        if (empty($date)) {
            return '';
        }

        // Check if it's just a year
        if (preg_match('/^\d{4}$/', $date)) {
            return $date;
        }

        // Check if it's YYYY-MM-DD
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $timestamp = strtotime($date);
            if ($timestamp) {
                return date('Y-m-d', $timestamp);
            }
        }

        return $date;
    }

    /**
     * A date typed by a person, as YYYY-MM-DD, or null when it cannot be read
     * without guessing.
     *
     * strtotime() alone read "1950" as 19:50 today and "c. 1950" as today, so
     * archival dates silently became the import date (audit, Dec 2026). Here a bare
     * year or year-month becomes the first day (or the last with $end); a fuller
     * date is accepted only when the year it yields is the year written in it.
     */
    public static function toIsoDate(?string $value, bool $end = false): ?string
    {
        $value = trim((string) $value);
        if ('' === $value) {
            return null;
        }
        if (preg_match('/^(\d{4})$/', $value, $m)) {
            return $end ? $m[1].'-12-31' : $m[1].'-01-01';
        }
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $value, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            $first = sprintf('%s-%02d-01', $m[1], (int) $m[2]);

            return $end ? date('Y-m-t', strtotime($first)) : $first;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%s-%02d-%02d', $m[1], (int) $m[2], (int) $m[3]) : null;
        }
        // 03/12/1950 is 3 December here and 12 March in the US: take it only when
        // one part cannot be a month.
        if (preg_match('#^(\d{1,2})[/.](\d{1,2})[/.](\d{4})$#', $value, $m)) {
            [$a, $b, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            [$d, $mo] = $a > 12 ? [$a, $b] : ($b > 12 ? [$b, $a] : [0, 0]);

            return ($d && checkdate($mo, $d, $y)) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
        }
        if (!preg_match('/\b(\d{4})\b/', $value, $year)) {
            return null;
        }
        $ts = strtotime($value);

        return (false !== $ts && date('Y', $ts) === $year[1]) ? date('Y-m-d', $ts) : null;
    }
}
