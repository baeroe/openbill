<?php

namespace App\Actions;

use App\Models\RecurringDocument;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;

/** A paused plan generates nothing; ResumeRecurringDocument does not catch up the paused periods. */
final class PauseRecurringDocument
{
    public function handle(Actor $actor, RecurringDocument $plan): RecurringDocument
    {
        return DB::transaction(function () use ($plan): RecurringDocument {
            $plan = RecurringDocument::query()->lockForUpdate()->findOrFail($plan->id);
            $plan->paused_at ??= now()->toImmutable();
            $plan->save();

            return $plan;
        });
    }
}
