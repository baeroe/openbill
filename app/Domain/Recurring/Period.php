<?php

namespace App\Domain\Recurring;

use DateTimeImmutable;

/** The service period of one run, both days inclusive. */
final readonly class Period
{
    public function __construct(
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
    ) {}
}
