<?php

namespace App\Domain\Recurring;

use App\Enums\RecurringTiming;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Run dates and service periods of a recurring plan (spec 5.3). Run k = start_on + k × interval months, always
 * counted from the anchor with the day capped at the month's end (31.01. → 28.02. → 31.03.), never from the run
 * before (that would drift 31. → 28. → 28.). Dates are days: times and time zones of the input are dropped.
 */
final class Schedule
{
    private readonly DateTimeImmutable $start;

    private readonly ?DateTimeImmutable $end;

    public function __construct(
        DateTimeInterface $startOn,
        private readonly int $intervalMonths,
        private readonly RecurringTiming $timing,
        ?DateTimeInterface $endOn = null,
    ) {
        if ($intervalMonths < 1) {
            throw new InvalidArgumentException('The interval must be at least one month.');
        }
        $this->start = self::day($startOn);
        $this->end = $endOn === null ? null : self::day($endOn);
    }

    /** Run k, or null when it lies after end_on. */
    public function run(int $k): ?ScheduledRun
    {
        if ($k < 0) {
            return null;
        }
        $runOn = $this->anchorPlus($k);
        if ($this->end !== null && $runOn > $this->end) {
            return null;
        }
        // advance: period k starts at run k; arrears: it starts at run k−1 and ends the day before run k
        $first = $this->timing === RecurringTiming::Advance ? $k : $k - 1;

        return new ScheduledRun($k, $runOn, new Period(
            $this->anchorPlus($first),
            $this->anchorPlus($first + 1)->modify('-1 day'),
        ));
    }

    /** The run on exactly this date, or null when the date is no run date of this schedule. */
    public function runOn(DateTimeInterface $date): ?ScheduledRun
    {
        $date = self::day($date);
        $months = $this->monthsSinceStart($date);
        if ($months < 0 || $months % $this->intervalMonths !== 0) {
            return null;
        }
        $run = $this->run(intdiv($months, $this->intervalMonths));

        return $run !== null && $run->runOn == $date ? $run : null;
    }

    /**
     * The first run on or after $date whose period starts after $afterPeriodStart (the last generated period),
     * or null when the plan has ended by then. Resuming and extending a plan use it: nothing in between is caught up.
     */
    public function firstRunFrom(DateTimeInterface $date, ?DateTimeInterface $afterPeriodStart = null): ?ScheduledRun
    {
        $date = self::day($date);
        $after = $afterPeriodStart === null ? null : self::day($afterPeriodStart);
        // the month difference puts k at most one step too high (capped days), so start one below and walk up
        $k = max(0, intdiv(max(0, $this->monthsSinceStart($date)), $this->intervalMonths) - 1);
        while (($run = $this->run($k)) !== null) {
            if ($run->runOn >= $date && ($after === null || $run->period->start > $after)) {
                return $run;
            }
            $k++;
        }

        return null;
    }

    /**
     * Up to $count runs, starting with the first on or after $from.
     *
     * @return list<ScheduledRun>
     */
    public function nextRuns(DateTimeInterface $from, int $count): array
    {
        $runs = [];
        $run = $this->firstRunFrom($from);
        while ($run !== null && count($runs) < $count) {
            $runs[] = $run;
            $run = $this->run($run->index + 1);
        }

        return $runs;
    }

    /** start_on + k × interval months, the day capped at the end of the target month (k = −1 for arrears). */
    private function anchorPlus(int $k): DateTimeImmutable
    {
        $months = (int) $this->start->format('Y') * 12 + (int) $this->start->format('n') - 1 + $k * $this->intervalMonths;
        $year = intdiv($months, 12);
        $month = $months % 12 + 1;
        $first = $this->start->setDate($year, $month, 1);

        return $first->setDate($year, $month, min((int) $this->start->format('j'), (int) $first->format('t')));
    }

    private function monthsSinceStart(DateTimeImmutable $date): int
    {
        return ((int) $date->format('Y') - (int) $this->start->format('Y')) * 12
            + (int) $date->format('n') - (int) $this->start->format('n');
    }

    private static function day(DateTimeInterface $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}
