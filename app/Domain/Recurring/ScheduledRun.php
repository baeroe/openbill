<?php

namespace App\Domain\Recurring;

use DateTimeImmutable;

/** Run k of a schedule: its date and the period it covers. */
final readonly class ScheduledRun
{
    public function __construct(
        public int $index,
        public DateTimeImmutable $runOn,
        public Period $period,
    ) {}
}
