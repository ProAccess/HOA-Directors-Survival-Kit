<?php

namespace HOAKit;

/**
 * The dates on which new state laws commonly take effect (law_change_recheck_dates in config.php, January 1 and July 1 by
 * default). Anything learned about the law before one of these dates may be out of date after it.
 */
final class LawChangeDates
{
    /** The first of these month-day dates after a moment, as a timestamp. */
    public static function next(int $from, array $dates): int
    {
        $year = (int)date('Y', $from);
        $upcoming = [];
        foreach ([$year, $year + 1] as $y) {
            foreach ($dates ?: ['01-01', '07-01'] as $monthDay) {
                $time = strtotime("{$y}-{$monthDay} 00:00:00");
                if ($time !== false && $time > $from) {
                    $upcoming[] = $time;
                }
            }
        }
        return $upcoming ? min($upcoming) : $from + 365 * 86400;
    }
}
