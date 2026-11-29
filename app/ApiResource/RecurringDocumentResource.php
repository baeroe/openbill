<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Domain\Recurring\ScheduledRun;
use App\Http\Api\ApiMiddleware;
use App\Models\RecurringDocument;
use App\State\Processor\RecurringDocumentProcessor;
use App\State\Provider\RecurringDocumentProvider;
use Carbon\CarbonImmutable;

/**
 * Plan of a recurring document: generates drafts from its template on fixed dates. The template is a hidden
 * document; read and change its content with GET|PATCH /api/documents/{template_document_id}.
 */
#[ApiResource(
    shortName: 'RecurringDocument',
    normalizationContext: Normalization::CONTEXT,
    operations: [
        new GetCollection(
            uriTemplate: '/recurring-documents',
            middleware: ApiMiddleware::READ,
            provider: RecurringDocumentProvider::class,
            parameters: [
                'customer_id' => new QueryParameter(description: 'customer ULID of the template'),
                'type' => new QueryParameter(description: 'offer, confirmation, invoice or text'),
            ],
        ),
        new Get(uriTemplate: '/recurring-documents/{id}', middleware: ApiMiddleware::READ, provider: RecurringDocumentProvider::class),
        new Post(
            uriTemplate: '/recurring-documents',
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: RecurringDocumentProcessor::class,
            description: 'New plan with a new template (type, optional customer_id) or a copy of from_document_id (any document but a cancellation), plus name, interval_months (1–24), timing (advance or arrears), start_on, optional end_on.',
        ),
        new Patch(
            uriTemplate: '/recurring-documents/{id}',
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: RecurringDocumentProcessor::class,
            description: 'name and end_on any time; start_on, interval_months and timing only until the first draft was generated (409 recurring_schedule_locked).',
        ),
        new Delete(
            uriTemplate: '/recurring-documents/{id}',
            middleware: ApiMiddleware::WRITE,
            read: false,
            processor: RecurringDocumentProcessor::class,
            description: 'Deletes the plan and its template; generated documents stay.',
        ),
        new Post(
            uriTemplate: '/recurring-documents/{id}/pause',
            name: 'recurring_pause',
            status: 200,
            input: false,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: RecurringDocumentProcessor::class,
        ),
        new Post(
            uriTemplate: '/recurring-documents/{id}/resume',
            name: 'recurring_resume',
            status: 200,
            input: false,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: RecurringDocumentProcessor::class,
            description: 'Continues with the first run from today; paused periods are not caught up.',
        ),
        new Post(
            uriTemplate: '/recurring-documents/{id}/generate',
            name: 'recurring_generate',
            status: 201,
            input: false,
            output: DocumentResource::class,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: RecurringDocumentProcessor::class,
            description: 'Generates the draft of the next run now (also a future one) and answers with it; paused or ended: 409 recurring_inactive.',
        ),
    ],
)]
final class RecurringDocumentResource
{
    /**
     * @param  array{id: string, number: string, name: string}|null  $customer
     * @param  list<array{run_on: string, period_start: string, period_end: string}>  $next_runs
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public string $id,
        public string $name,
        #[ApiProperty(writable: false, description: 'the template, a hidden document: GET|PATCH /api/documents/{template_document_id}')]
        public ?string $template_document_id,
        #[ApiProperty(writable: false, description: 'document type of the template')]
        public ?string $type,
        #[ApiProperty(writable: false, description: 'customer of the template (short form)')]
        public ?array $customer,
        public int $interval_months,
        #[ApiProperty(description: 'advance: the period starts at the run; arrears: the period ends the day before the run')]
        public string $timing,
        public string $start_on,
        public ?string $end_on,
        #[ApiProperty(writable: false, description: 'null: the plan has ended')]
        public ?string $next_run_on,
        #[ApiProperty(writable: false)]
        public bool $paused,
        #[ApiProperty(writable: false)]
        public ?string $paused_at,
        #[ApiProperty(writable: false)]
        public ?string $last_run_at,
        #[ApiProperty(writable: false, description: 'message of the last failed run, null after a successful one')]
        public ?string $last_error,
        #[ApiProperty(writable: false, description: 'number of documents generated so far')]
        public int $generated_count,
        #[ApiProperty(writable: false, description: 'the next (up to) 3 runs with their periods; empty when ended')]
        public array $next_runs,
        #[ApiProperty(writable: false)]
        public ?string $created_at,
        #[ApiProperty(writable: false)]
        public ?string $updated_at,
    ) {}

    /** $plan with template.customer (withTrashed) and documents_count loaded, see RecurringDocumentProvider::query(). */
    public static function fromModel(RecurringDocument $plan): self
    {
        $plan->loadMissing(['template.customer' => fn ($customer) => $customer->withTrashed()]);
        if ($plan->getAttribute('documents_count') === null) {
            $plan->loadCount('documents');
        }
        $template = $plan->template;
        $customer = $template?->customer;
        $next = $plan->next_run_on;
        // a paused plan continues from today at the earliest (ResumeRecurringDocument)
        $from = $next !== null && $plan->paused_at !== null ? max($next, CarbonImmutable::today()) : $next;

        return new self(
            id: $plan->id,
            name: $plan->name,
            template_document_id: $plan->template_document_id,
            type: $template?->type->value,
            customer: $customer === null ? null : ['id' => $customer->id, 'number' => $customer->number, 'name' => $customer->name],
            interval_months: $plan->interval_months,
            timing: $plan->timing->value,
            start_on: $plan->start_on->toDateString(),
            end_on: $plan->end_on?->toDateString(),
            next_run_on: $next?->toDateString(),
            paused: $plan->paused_at !== null,
            paused_at: $plan->paused_at?->toAtomString(),
            last_run_at: $plan->last_run_at?->toAtomString(),
            last_error: $plan->last_error,
            generated_count: (int) $plan->getAttribute('documents_count'),
            next_runs: $from === null ? [] : array_map(fn (ScheduledRun $run): array => [
                'run_on' => $run->runOn->format('Y-m-d'),
                'period_start' => $run->period->start->format('Y-m-d'),
                'period_end' => $run->period->end->format('Y-m-d'),
            ], $plan->schedule()->nextRuns($from, 3)),
            created_at: $plan->created_at?->toAtomString(),
            updated_at: $plan->updated_at?->toAtomString(),
        );
    }
}
