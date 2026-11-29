<?php

use App\Actions\CreateRecurringDocument;
use App\Models\Customer;
use App\Models\Document;
use Illuminate\Support\Facades\Concurrency;
use Tests\Integration\ParallelAllocation;

it('generates each period exactly once when app:generate-recurring runs in parallel', function () {
    $plans = array_map(fn (int $i) => app(CreateRecurringDocument::class)->handle(systemActor(), [
        'name' => "Monitoring {$i}",
        'type' => 'invoice',
        'customer_id' => Customer::factory()->create()->id,
        'interval_months' => 1,
        'timing' => 'advance',
        'start_on' => '2026-08-01',
    ]), range(1, 3));

    // four processes race for three plans with four missed months each
    $codes = Concurrency::driver('process')->run(array_fill(0, 4, ParallelAllocation::generateRecurringTask('2026-11-15 10:00')));

    expect($codes)->toBe([0, 0, 0, 0]);
    foreach ($plans as $plan) {
        expect(Document::query()->where('recurring_document_id', $plan->id)->orderBy('recurring_period_start')->pluck('recurring_period_start')->map->toDateString()->all())
            ->toBe(['2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01'])
            ->and($plan->refresh()->next_run_on->toDateString())->toBe('2026-12-01')
            ->and($plan->last_error)->toBeNull();
    }
});
