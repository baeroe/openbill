<?php

namespace App\Domain\Recurring;

use App\Domain\Formatting\DisplayDate;
use IntlDateFormatter;

/** {month}, {year} and {period} in texts of generated drafts (spec 5.6); any other {…} stays as it is. */
final class Placeholders
{
    public static function apply(string $text, Period $period, string $locale): string
    {
        if (! str_contains($text, '{')) {
            return $text;
        }

        return strtr($text, [
            '{month}' => self::monthName($period, $locale),
            '{year}' => $period->start->format('Y'),
            '{period}' => DisplayDate::format($period->start, $locale).' – '.DisplayDate::format($period->end, $locale),
        ]);
    }

    /** The stand-alone month name of the period's start in the document language ("März", "March"). */
    private static function monthName(Period $period, string $locale): string
    {
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $period->start->getTimezone(), IntlDateFormatter::GREGORIAN, 'LLLL');

        return (string) $formatter->format($period->start);
    }
}
