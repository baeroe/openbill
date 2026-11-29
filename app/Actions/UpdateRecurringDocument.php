<?php

namespace App\Actions;

use App\Exceptions\ActionNotAllowedException;
use App\Models\RecurringDocument;
use App\Support\Actor;
use App\Support\TrimmedInput;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Changes a plan (spec 5.5). name and end_on any time; start_on, interval_months and timing only until the plan
 * has generated something (else gaps or double periods). Moving end_on before next_run_on ends the plan; extending
 * an ended plan continues with the first run from today after the last generated period (nothing is caught up).
 */
final class UpdateRecurringDocument
{
    private const SCHEDULE = ['start_on', 'interval_months', 'timing'];

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ActionNotAllowedException|ValidationException
     */
    public function handle(Actor $actor, RecurringDocument $plan, array $input): RecurringDocument
    {
        $input = TrimmedInput::strings($input, ['name']);
        $rules = array_map(fn (array $rules): array => ['sometimes', ...$rules], CreateRecurringDocument::planRules());
        $data = Validator::make($input, $rules)->validate();

        return DB::transaction(function () use ($plan, $data): RecurringDocument {
            $plan = RecurringDocument::query()->lockForUpdate()->findOrFail($plan->id);
            $wasEnded = $plan->next_run_on === null;
            $plan->fill($data);

            if ($plan->isDirty(self::SCHEDULE) && $plan->last_run_at !== null) {
                throw ActionNotAllowedException::recurringScheduleLocked();
            }
            // end_on against the start the plan will have (the input may change only one of both)
            Validator::make(
                ['start_on' => $plan->start_on->toDateString(), 'end_on' => $plan->end_on?->toDateString()],
                ['end_on' => ['nullable', 'after_or_equal:start_on']],
            )->validate();

            if ($plan->last_run_at === null) {
                // before the first run: the plan starts at start_on (a start after end_on is caught above)
                $plan->next_run_on = $plan->start_on;
            } elseif ($plan->isDirty('end_on')) {
                if ($wasEnded) {
                    $lastPeriod = $plan->documents()->max('recurring_period_start');
                    $next = $plan->schedule()->firstRunFrom(CarbonImmutable::today(), $lastPeriod === null ? null : CarbonImmutable::parse($lastPeriod));
                    $plan->forceFill(['next_run_on' => $next?->runOn]);
                } elseif ($plan->end_on !== null && $plan->next_run_on > $plan->end_on) {
                    $plan->next_run_on = null;
                }
            }
            $plan->save();

            return $plan->refresh();
        });
    }
}
