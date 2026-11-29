<?php

namespace App\Actions;

use App\Enums\EventAction;
use App\Models\RecurringDocument;
use App\Support\Actor;
use App\Support\EventLog;
use Illuminate\Support\Facades\DB;

/**
 * Soft-deletes a plan and deletes its template (spec 5.5). Generated documents stay unchanged and keep
 * recurring_document_id, which is why plans are never deleted for real (finalized documents are locked).
 */
final class DeleteRecurringDocument
{
    public function handle(Actor $actor, RecurringDocument $plan): void
    {
        DB::transaction(function () use ($actor, $plan): void {
            $plan = RecurringDocument::query()->lockForUpdate()->findOrFail($plan->id);
            $template = $plan->template;
            $plan->forceFill(['template_document_id' => null])->save();
            $plan->delete();

            if ($template !== null) {
                EventLog::record($template, $actor, EventAction::Deleted, ['type' => $template->type->value, 'customer_id' => $template->customer_id]);
                $template->delete();
            }
        });
    }
}
