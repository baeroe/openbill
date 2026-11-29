<?php

namespace App\Actions;

use App\Models\RecurringDocument;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Resumes a paused plan with the first run from today on: paused periods are skipped, not caught up (spec 5.3). */
final class ResumeRecurringDocument
{
    public function handle(Actor $actor, RecurringDocument $plan): RecurringDocument
    {
        return DB::transaction(function () use ($plan): RecurringDocument {
            $plan = RecurringDocument::query()->lockForUpdate()->findOrFail($plan->id);
            if ($plan->paused_at === null) {
                return $plan;
            }
            if ($plan->next_run_on !== null) {
                // next_run_on is the first run not generated yet (it may lie ahead after "generate now")
                $plan->forceFill(['next_run_on' => $plan->schedule()->firstRunFrom(max(CarbonImmutable::today(), $plan->next_run_on))?->runOn]);
            }
            $plan->paused_at = null;
            $plan->save();

            return $plan;
        });
    }
}
