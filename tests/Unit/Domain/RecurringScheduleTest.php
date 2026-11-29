<?php

use App\Domain\Recurring\Period;
use App\Domain\Recurring\Placeholders;
use App\Domain\Recurring\Schedule;
use App\Domain\Recurring\ScheduledRun;
use App\Enums\RecurringTiming;

function day(string $date): DateTimeImmutable
{
    return new DateTimeImmutable($date);
}

/** @param list<ScheduledRun> $runs */
function runDates(array $runs): array
{
    return array_map(fn (ScheduledRun $r) => $r->runOn->format('Y-m-d'), $runs);
}

function periodText(?ScheduledRun $run): string
{
    return $run === null ? 'none' : $run->period->start->format('Y-m-d').'..'.$run->period->end->format('Y-m-d');
}

it('counts every run from the anchor and caps at the month end', function () {
    $schedule = new Schedule(day('2026-01-31'), 1, RecurringTiming::Advance);

    expect(runDates($schedule->nextRuns(day('2026-01-01'), 5)))
        ->toBe(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31']);
});

it('hits the leap day and returns to the 29th', function () {
    $schedule = new Schedule(day('2027-02-28'), 12, RecurringTiming::Advance);
    expect(runDates($schedule->nextRuns(day('2027-01-01'), 2)))->toBe(['2027-02-28', '2028-02-28']);

    $leap = new Schedule(day('2028-02-29'), 12, RecurringTiming::Advance);
    expect(runDates($leap->nextRuns(day('2028-01-01'), 5)))
        ->toBe(['2028-02-29', '2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']);

    $monthly = new Schedule(day('2028-01-29'), 1, RecurringTiming::Advance);
    expect(runDates($monthly->nextRuns(day('2028-01-01'), 3)))->toBe(['2028-01-29', '2028-02-29', '2028-03-29']);
});

it('runs quarterly and yearly with their periods', function () {
    $quarterly = new Schedule(day('2026-01-01'), 3, RecurringTiming::Advance);
    expect(runDates($quarterly->nextRuns(day('2026-01-01'), 4)))->toBe(['2026-01-01', '2026-04-01', '2026-07-01', '2026-10-01'])
        ->and(periodText($quarterly->run(3)))->toBe('2026-10-01..2026-12-31');

    $yearly = new Schedule(day('2026-01-01'), 12, RecurringTiming::Arrears);
    expect(runDates($yearly->nextRuns(day('2026-06-01'), 2)))->toBe(['2027-01-01', '2028-01-01'])
        ->and(periodText($yearly->run(1)))->toBe('2026-01-01..2026-12-31');
});

it('covers the month from the run in advance and the month before it in arrears', function () {
    $advance = new Schedule(day('2026-11-01'), 1, RecurringTiming::Advance);
    expect(periodText($advance->runOn(day('2026-11-01'))))->toBe('2026-11-01..2026-11-30');

    $arrears = new Schedule(day('2026-11-01'), 1, RecurringTiming::Arrears);
    expect(periodText($arrears->runOn(day('2026-12-01'))))->toBe('2026-11-01..2026-11-30')
        ->and(periodText($arrears->run(0)))->toBe('2026-10-01..2026-10-31');
});

it('leaves no gap between periods after a capped run', function () {
    $schedule = new Schedule(day('2026-01-31'), 1, RecurringTiming::Advance);

    expect(periodText($schedule->run(0)))->toBe('2026-01-31..2026-02-27')
        ->and(periodText($schedule->run(1)))->toBe('2026-02-28..2026-03-30')
        ->and(periodText($schedule->run(2)))->toBe('2026-03-31..2026-04-29');
});

it('includes a run that falls exactly on end_on and nothing after', function () {
    $schedule = new Schedule(day('2026-01-15'), 1, RecurringTiming::Advance, day('2026-03-15'));

    expect(runDates($schedule->nextRuns(day('2026-01-01'), 10)))->toBe(['2026-01-15', '2026-02-15', '2026-03-15'])
        ->and($schedule->run(3))->toBeNull()
        ->and($schedule->firstRunFrom(day('2026-03-16')))->toBeNull();
});

it('finds a run only on run dates', function () {
    $schedule = new Schedule(day('2026-01-31'), 1, RecurringTiming::Advance);

    expect($schedule->runOn(day('2026-02-28'))?->index)->toBe(1)
        ->and($schedule->runOn(day('2026-02-27')))->toBeNull()
        ->and($schedule->runOn(day('2025-12-31')))->toBeNull();
});

it('resumes at the first run on or after a day and after the last generated period', function () {
    $schedule = new Schedule(day('2026-01-31'), 1, RecurringTiming::Arrears);

    expect($schedule->firstRunFrom(day('2026-04-01'))?->runOn->format('Y-m-d'))->toBe('2026-04-30')
        ->and($schedule->firstRunFrom(day('2026-02-28'))?->runOn->format('Y-m-d'))->toBe('2026-02-28')
        ->and($schedule->firstRunFrom(day('2025-06-01'))?->index)->toBe(0)
        // the period starting 2026-04-30 was already generated: the next run is the one after
        ->and($schedule->firstRunFrom(day('2026-04-01'), day('2026-04-30'))?->runOn->format('Y-m-d'))->toBe('2026-06-30');
});

it('ignores the time and time zone of the input', function () {
    $schedule = new Schedule(new DateTimeImmutable('2026-03-01 23:30', new DateTimeZone('Europe/Berlin')), 1, RecurringTiming::Advance);

    expect($schedule->run(0)?->runOn->format('Y-m-d'))->toBe('2026-03-01')
        ->and($schedule->runOn(new DateTimeImmutable('2026-04-01 08:00'))?->index)->toBe(1);
});

it('rejects an interval below one month', function () {
    new Schedule(day('2026-01-01'), 0, RecurringTiming::Advance);
})->throws(InvalidArgumentException::class);

it('fills month, year and period in the document language', function () {
    $period = new Period(day('2026-03-01'), day('2026-03-31'));

    expect(Placeholders::apply('Monitoring {month} {year} ({period})', $period, 'de'))
        ->toBe('Monitoring März 2026 (01.03.2026 – 31.03.2026)')
        ->and(Placeholders::apply('Monitoring {month} {year} ({period})', $period, 'en'))
        ->toBe('Monitoring March 2026 (Mar 1, 2026 – Mar 31, 2026)');
});

it('replaces every occurrence and keeps unknown placeholders', function () {
    $period = new Period(day('2026-11-01'), day('2027-01-31'));

    expect(Placeholders::apply('{month}/{month} {year}{year} {Month} {customer} {period', $period, 'en'))
        ->toBe('November/November 20262026 {Month} {customer} {period')
        ->and(Placeholders::apply('{period}', $period, 'de'))->toBe('01.11.2026 – 31.01.2027')
        ->and(Placeholders::apply('no placeholders', $period, 'de'))->toBe('no placeholders');
});
