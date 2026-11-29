<?php

namespace App\Domain\Formatting;

use DateTimeInterface;

/** A date as documents show it: the Liquid filter `date` without a format and the recurring placeholder {period}. */
final class DisplayDate
{
    public static function format(DateTimeInterface $date, string $locale): string
    {
        return $date->format($locale === 'de' ? 'd.m.Y' : 'M j, Y');
    }
}
