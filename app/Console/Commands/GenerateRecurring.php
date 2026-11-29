<?php

namespace App\Console\Commands;

use App\Actions\GenerateRecurringDraft;
use App\Models\RecurringDocument;
use App\Support\Actor;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generates the due drafts of all active plans (spec 5.4), hourly via the scheduler (routes/console.php). Missed
 * runs are caught up, one draft per period. A failing plan keeps its next_run_on, gets last_error and is retried
 * on the next run; the other plans go on.
 */
class GenerateRecurring extends Command
{
    protected $signature = 'app:generate-recurring
        {--dry-run : Only list the plans that are due}';

    protected $description = 'Generate the due drafts of recurring documents';

    public function handle(GenerateRecurringDraft $generate): int
    {
        $today = CarbonImmutable::today();
        $due = RecurringDocument::query()
            ->whereNull('paused_at')->whereNotNull('template_document_id')
            ->whereNotNull('next_run_on')->whereDate('next_run_on', '<=', $today)
            ->orderBy('next_run_on')->get();

        $count = 0;
        $failed = 0;
        foreach ($due as $plan) {
            if ($this->option('dry-run')) {
                $this->line(sprintf('due: %s (%s, next run %s)', $plan->name, $plan->id, $plan->next_run_on?->toDateString()));

                continue;
            }
            try {
                // one run per call; stops when the plan is no longer due (or next_run_on did not move)
                do {
                    $before = $plan->next_run_on;
                    $document = $generate->handle(Actor::system(), $plan);
                    if ($document !== null) {
                        $count++;
                        $this->line(sprintf('generated %s for %s (%s)', $document->id, $plan->name, $document->recurring_period_start?->toDateString()));
                    }
                    $plan = $plan->refresh();
                } while ($plan->isActive() && $plan->next_run_on <= $today && $plan->next_run_on != $before);
            } catch (Throwable $e) {
                $failed++;
                Log::error('Recurring document failed to generate', ['recurring_document_id' => $plan->id, 'exception' => $e]);
                $plan->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();
                $this->error(sprintf('failed %s (%s): %s', $plan->name, $plan->id, $e->getMessage()));
            }
        }

        if ($this->option('dry-run')) {
            $this->info(sprintf('%d plan(s) due (dry run, nothing generated).', $due->count()));
        } else {
            $this->info(sprintf('%d draft(s) generated, %d plan(s) failed.', $count, $failed));
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
