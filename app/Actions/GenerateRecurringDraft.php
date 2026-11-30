<?php

namespace App\Actions;

use App\Domain\Fields\FieldDefinitionData;
use App\Domain\Fields\FieldRegistry;
use App\Domain\Recurring\Period;
use App\Domain\Recurring\Placeholders;
use App\Enums\EventAction;
use App\Enums\FieldScope;
use App\Enums\FieldType;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Document;
use App\Models\DocumentTypeSetting;
use App\Models\RecurringDocument;
use App\Support\Actor;
use App\Support\DocumentCopier;
use App\Support\DocumentDeadlines;
use App\Support\DomainMapper;
use App\Support\EventLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Generates the draft of one run, the plan's next_run_on (spec 5.4): dated today, service period of the run,
 * due date/validity like a new draft, placeholders replaced, then next_run_on moves to the following run.
 * The plan row is locked, so parallel runs (two containers, double click) wait and see the moved date.
 * A period that already has a document is skipped. $now ("generate now"): also a run in the future, and a
 * paused or ended plan is 409 instead of null.
 */
final class GenerateRecurringDraft
{
    public function __construct(private readonly DocumentCopier $copier) {}

    /**
     * @throws ActionNotAllowedException
     */
    public function handle(Actor $actor, RecurringDocument $plan, bool $now = false): ?Document
    {
        return DB::transaction(function () use ($actor, $plan, $now): ?Document {
            $plan = RecurringDocument::query()->lockForUpdate()->find($plan->id);
            if ($plan === null || ! $plan->isActive()) {
                return $now ? throw ActionNotAllowedException::recurringInactive() : null;
            }
            $today = CarbonImmutable::today();
            if (! $now && $plan->next_run_on > $today) {
                return null;
            }

            $schedule = $plan->schedule();
            $run = $schedule->runOn($plan->next_run_on) ?? $schedule->firstRunFrom($plan->next_run_on);
            $document = null;
            if ($run !== null && ! Document::query()->where('recurring_document_id', $plan->id)->whereDate('recurring_period_start', $run->period->start)->exists()) {
                $document = $this->generate($actor, $plan, $run->period, $today);
            }

            $plan->forceFill([
                'next_run_on' => $run === null ? null : $schedule->run($run->index + 1)?->runOn,
                'last_run_at' => now(),
                'last_error' => null,
            ])->save();

            return $document;
        });
    }

    private function generate(Actor $actor, RecurringDocument $plan, Period $period, CarbonImmutable $today): Document
    {
        $template = $plan->template()->with('groups.positions')->firstOrFail();
        $locale = $template->locale;
        $text = fn (?string $value): ?string => $value === null ? null : Placeholders::apply($value, $period, $locale);
        $definitions = DomainMapper::currentFieldDefinitions();
        $custom = fn (?array $values, FieldScope $scope): array => self::customTexts($values ?? [], FieldRegistry::forScope($definitions, $scope, $template->type), $text);
        $setting = DocumentTypeSetting::query()->findOrFail($template->type->value);

        $document = $this->copier->copy($template, [
            'date' => $today->toDateString(),
            'service_date' => $period->start->format('Y-m-d'),
            'service_date_end' => $period->end->format('Y-m-d'),
            ...DocumentDeadlines::for($setting, $template->type, $today),
            'intro' => $text($template->intro),
            'closing' => $text($template->closing),
            'title' => $text($template->title),
            'body' => $text($template->body),
            'mail_subject' => $text($template->mail_subject),
            'mail_body' => $text($template->mail_body),
            'custom' => $custom($template->custom, FieldScope::Document),
            'recurring_document_id' => $plan->id,
            'recurring_period_start' => $period->start->format('Y-m-d'),
            'created_by' => $actor->userId ?? $plan->created_by,
        ], fn (array $groups): array => array_map(fn (array $group): array => [
            ...$group,
            'title' => $text($group['title']),
            'positions' => array_map(fn (array $position): array => [
                ...$position,
                'title' => $text($position['title']),
                'description' => $text($position['description']),
                'custom' => $custom($position['custom'], FieldScope::Position),
            ], $group['positions']),
        ], $groups));

        EventLog::record($document, $actor, EventAction::Generated, [
            'recurring_document_id' => $plan->id,
            'period_start' => $period->start->format('Y-m-d'),
            'period_end' => $period->end->format('Y-m-d'),
        ]);

        return $document;
    }

    /**
     * Placeholders in the values of text and textarea fields; every other value stays.
     *
     * @param  array<string, mixed>  $values
     * @param  list<FieldDefinitionData>  $definitions
     * @param  callable(?string): ?string  $text
     * @return array<string, mixed>
     */
    private static function customTexts(array $values, array $definitions, callable $text): array
    {
        foreach ($definitions as $definition) {
            if (in_array($definition->type, [FieldType::Text, FieldType::Textarea], true) && is_string($values[$definition->key] ?? null)) {
                $values[$definition->key] = $text($values[$definition->key]);
            }
        }

        return $values;
    }
}
