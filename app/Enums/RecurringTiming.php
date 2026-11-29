<?php

namespace App\Enums;

/** When a recurring document is generated relative to its service period (spec 5.3). */
enum RecurringTiming: string
{
    /** In advance: the period starts on the run date. */
    case Advance = 'advance';

    /** In arrears: the period ends the day before the run date. */
    case Arrears = 'arrears';
}
