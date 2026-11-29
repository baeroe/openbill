<?php

namespace App\Actions;

use App\Domain\Conversion\DocumentConverter;
use App\Domain\Lifecycle\StatusMachine;
use App\Domain\Recurring\Schedule;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\RecurringTiming;
use App\Enums\TaxationMode;
use App\Models\Document;
use App\Models\DocumentTypeSetting;
use App\Models\Organization;
use App\Models\RecurringDocument;
use App\Models\Template;
use App\Support\Actor;
use App\Support\DocumentChain;
use App\Support\DocumentInspector;

/**
 * Page context of the document editor (Inertia prop "context" of documents/show): everything the browser
 * must not decide itself – compliance profile, number preview, allowed status changes and conversions,
 * chain, small business, templates per document type. Reads only.
 */
final class DescribeDocumentPage
{
    public function __construct(
        private readonly AllocateDocumentNumber $numbers,
        private readonly DocumentInspector $inspector,
    ) {}

    /**
     * @return array{
     *     profile: string,
     *     next_number: string|null,
     *     small_business: bool,
     *     chain: list<array{id: string, type: string, status: string, number: string|null}>,
     *     templates: list<array{id: string, name: string, document_types: list<string>}>,
     *     allowed: array{finalize: bool, delete: bool, duplicate: bool, statuses: list<string>, conversions: list<string>, cancel: bool, recurring: bool},
     *     recurring: array{plan: RecurringDocument, documents: list<array{id: string, number: string|null, status: string, period_start: string|null}>}|null,
     *     recurring_source: array{plan_id: string, name: string, template_document_id: string|null, period_start: string, period_end: string|null}|null
     * }
     */
    public function handle(Actor $actor, Document $document): array
    {
        $setting = DocumentTypeSetting::query()->findOrFail($document->type->value);
        $draft = ! $document->isFinalized();
        $template = (bool) $document->is_template;

        return [
            'profile' => $setting->profile->value,
            // a template is never finalized, so it never gets a number
            'next_number' => $draft && ! $template ? $this->numbers->preview($document->type, $document->date->toDateString()) : null,
            'small_business' => $this->smallBusiness($document, $draft),
            'chain' => DocumentChain::for($document),
            'templates' => Template::query()->orderBy('name')->get(['id', 'name', 'manifest'])
                ->map(fn (Template $template): array => [
                    'id' => $template->id,
                    'name' => $template->name,
                    'document_types' => array_values(array_filter((array) ($template->manifest['documentTypes'] ?? []), 'is_string')),
                ])->values()->all(),
            'allowed' => $template ? self::TEMPLATE_ALLOWED : self::allowed($document, $draft),
            'recurring' => $template ? self::plan($document) : null,
            'recurring_source' => self::source($document),
        ];
    }

    /**
     * A template is edited like a draft but never finalized, converted, duplicated or deleted on its own (that goes
     * through its plan); `recurring` lets it start another plan (a new rhythm).
     */
    private const TEMPLATE_ALLOWED = ['finalize' => false, 'delete' => false, 'duplicate' => false, 'statuses' => [], 'conversions' => [], 'cancel' => false, 'recurring' => true];

    /**
     * The plan of a template (the page shapes it like the API) and its last generated documents (newest period first).
     *
     * @return array{plan: RecurringDocument, documents: list<array{id: string, number: string|null, status: string, period_start: string|null}>}|null
     */
    private static function plan(Document $template): ?array
    {
        $plan = RecurringDocument::query()->where('template_document_id', $template->id)->first();
        if ($plan === null) {
            return null;
        }

        return [
            'plan' => $plan,
            'documents' => $plan->documents()->orderByDesc('recurring_period_start')->limit(5)
                ->get(['id', 'number', 'status', 'recurring_period_start'])
                ->map(fn (Document $document): array => [
                    'id' => $document->id,
                    'number' => $document->number,
                    'status' => $document->status->value,
                    'period_start' => $document->recurring_period_start?->toDateString(),
                ])->values()->all(),
        ];
    }

    /**
     * A generated document: its plan (a deleted one without template) and the period it was generated for.
     *
     * @return array{plan_id: string, name: string, template_document_id: string|null, period_start: string, period_end: string|null}|null
     */
    private static function source(Document $document): ?array
    {
        $start = $document->recurring_period_start;
        $plan = $document->recurring_document_id === null ? null : RecurringDocument::withTrashed()->find($document->recurring_document_id);
        if ($plan === null || $start === null) {
            return null;
        }
        // periods start on the runs of the same schedule in advance; the first arrears period (before start_on) is the only one it misses
        $period = (new Schedule($plan->start_on, $plan->interval_months, RecurringTiming::Advance))->runOn($start)?->period;

        return [
            'plan_id' => $plan->id,
            'name' => $plan->name,
            'template_document_id' => $plan->trashed() ? null : $plan->template_document_id,
            'period_start' => $start->toDateString(),
            'period_end' => $period?->end->format('Y-m-d') ?? $document->service_date_end?->toDateString(),
        ];
    }

    private function smallBusiness(Document $document, bool $draft): bool
    {
        // a cancellation draft follows its invoice's snapshot (SnapshotBuilder::withInvoiceTax)
        if ($draft && $document->type !== DocumentType::Cancellation) {
            return Organization::current()->taxation_mode === TaxationMode::SmallBusiness;
        }
        $org = $this->inspector->sources($document)['org'] ?? [];

        return is_array($org) && ($org['taxation_mode'] ?? null) === TaxationMode::SmallBusiness->value;
    }

    /**
     * @return array{finalize: bool, delete: bool, duplicate: bool, statuses: list<string>, conversions: list<string>, cancel: bool, recurring: bool}
     */
    private static function allowed(Document $document, bool $draft): array
    {
        $type = $document->type;
        $status = $document->status;
        $cancelled = $document->cancelled_by_id !== null;

        $statuses = array_values(array_map(
            fn (DocumentStatus $to): string => $to->value,
            array_filter(StatusMachine::nextStatuses($type, $status), fn (DocumentStatus $to): bool => StatusMachine::canSetManually($type, $status, $to)),
        ));
        $conversions = array_values(array_filter(
            DocumentConverter::CONVERSIONS[$type->value],
            fn (string $target): bool => $target !== DocumentType::Cancellation->value
                && DocumentConverter::canConvert($type, $status, $cancelled, DocumentType::from($target)),
        ));

        return [
            'finalize' => $draft,
            'delete' => $draft,
            'duplicate' => $type !== DocumentType::Cancellation,
            'statuses' => $statuses,
            'conversions' => $conversions,
            'cancel' => DocumentConverter::canConvert($type, $status, $cancelled, DocumentType::Cancellation),
            'recurring' => $type !== DocumentType::Cancellation,
        ];
    }
}
