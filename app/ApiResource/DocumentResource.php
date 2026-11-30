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
use App\ApiResource\Input\ConvertInput;
use App\ApiResource\Input\StatusInput;
use App\Domain\Lifecycle\StatusMachine;
use App\Http\Api\ApiMiddleware;
use App\Models\Document;
use App\Models\Position;
use App\Models\PositionGroup;
use App\Models\SentMail;
use App\State\Processor\DocumentActionProcessor;
use App\State\Processor\DocumentProcessor;
use App\State\Provider\DocumentProvider;
use App\Support\DocumentInspector;
use App\Support\InvoiceBalance;
use App\Support\IssueList;
use App\Support\LegalLinks;
use ArrayObject;
use Carbon\CarbonImmutable;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Offer, order confirmation, invoice, cancellation or text document. Groups and positions are embedded; they are
 * writable only while the document is a draft. Lists show the short form (no texts, groups, totals, issues).
 */
#[ApiResource(
    shortName: 'Document',
    normalizationContext: [...Normalization::CONTEXT, 'groups' => [self::ITEM]],
    operations: [
        new GetCollection(
            uriTemplate: '/documents',
            middleware: ApiMiddleware::READ,
            provider: DocumentProvider::class,
            normalizationContext: [...Normalization::CONTEXT, 'groups' => [self::LIST]],
            parameters: [
                'type' => new QueryParameter(description: 'offer, confirmation, invoice, cancellation or text'),
                'status' => new QueryParameter(description: 'draft, open, accepted, rejected, done, paid, cancelled, closed, or overdue (open invoices past their due date)'),
                'customer_id' => new QueryParameter(description: 'customer ULID'),
                'q' => new QueryParameter(description: 'number or customer name contains'),
                'date_from' => new QueryParameter(description: 'document date from (YYYY-MM-DD)'),
                'date_to' => new QueryParameter(description: 'document date until (YYYY-MM-DD)'),
                'sort' => new QueryParameter(description: 'date, number, updated_at or gross_total; prefix "-" for descending (default -date)'),
            ],
        ),
        new Get(uriTemplate: '/documents/{id}', middleware: ApiMiddleware::READ, provider: DocumentProvider::class),
        new Post(
            uriTemplate: '/documents',
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: DocumentProcessor::class,
            description: 'Creates a draft: type (offer, confirmation, invoice, text), customer_id (optional for text), date and any field PATCH takes.',
        ),
        new Patch(
            uriTemplate: '/documents/{id}',
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: DocumentProcessor::class,
            description: 'Saves a draft (autosave). Missing keys stay, "groups" replaces all groups and positions. Finalized: 409.',
        ),
        new Delete(uriTemplate: '/documents/{id}', middleware: ApiMiddleware::WRITE, read: false, processor: DocumentProcessor::class),
        new Post(
            uriTemplate: '/documents/{id}/finalize',
            name: 'document_finalize',
            status: 200,
            input: false,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: DocumentActionProcessor::class,
            description: 'Checks the profile, allocates the number, freezes master data and archives PDF (and e-invoice XML).',
        ),
        new Post(
            uriTemplate: '/documents/{id}/status',
            name: 'document_status',
            status: 200,
            input: StatusInput::class,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: DocumentActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/documents/{id}/convert',
            name: 'document_convert',
            status: 200,
            input: ConvertInput::class,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: DocumentActionProcessor::class,
        ),
        new Post(
            uriTemplate: '/documents/{id}/cancel',
            name: 'document_cancel',
            status: 200,
            input: false,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: DocumentActionProcessor::class,
            description: 'Creates (or returns) the cancellation draft of an open or paid invoice.',
        ),
        new Post(
            uriTemplate: '/documents/{id}/duplicate',
            name: 'document_duplicate',
            status: 201,
            input: false,
            middleware: ApiMiddleware::WRITE,
            read: false,
            deserialize: false,
            processor: DocumentActionProcessor::class,
        ),
    ],
)]
final class DocumentResource
{
    public const LIST = 'document:list';

    public const ITEM = 'document:item';

    /**
     * @param  ArrayObject<string, mixed>  $custom
     * @param  list<array<string, mixed>>  $groups
     * @param  array<string, mixed>|null  $totals
     * @param  list<array{path: string, message: string, code: string}>  $issues
     * @param  list<string>  $dropped_fields
     * @param  list<array<string, mixed>>  $mails
     * @param  list<string>|list<array<string, mixed>>  $attachments
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public string $id,
        #[Groups([self::LIST, self::ITEM])]
        public string $type,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public string $status,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $number,
        #[Groups([self::LIST, self::ITEM])]
        public string $date,
        #[Groups([self::LIST, self::ITEM])]
        public ?string $customer_id,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $customer_name,
        #[Groups([self::LIST, self::ITEM])]
        public ?string $contact_id,
        #[Groups([self::ITEM])]
        public ?string $service_date,
        #[Groups([self::ITEM])]
        public ?string $service_date_end,
        #[Groups([self::LIST, self::ITEM])]
        public ?string $due_date,
        #[Groups([self::LIST, self::ITEM])]
        public ?string $valid_until,
        #[Groups([self::ITEM])]
        public string $intro,
        #[Groups([self::ITEM])]
        public string $closing,
        #[ApiProperty(description: 'not for text documents: mail subject (Liquid, at most 255 characters); empty: the default of the document type. New drafts start with that default; rendered by GET /api/documents/{id}/mail-preview')]
        #[Groups([self::ITEM])]
        public ?string $mail_subject,
        #[ApiProperty(description: 'not for text documents: mail text (plain text with Liquid, at most 20000 characters); empty: the text block of the document type, else the built-in text')]
        #[Groups([self::ITEM])]
        public ?string $mail_body,
        #[ApiProperty(description: 'text documents only: title')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $title,
        #[ApiProperty(description: 'text documents only: Markdown text (at most 100000 characters)')]
        #[Groups([self::ITEM])]
        public ?string $body,
        #[ApiProperty(description: 'text documents only: short name (a-z, 0-9, hyphens), shared by all versions of a text')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $slug,
        #[ApiProperty(description: 'text documents only: publicly readable after finalizing (needs slug, no customer)')]
        #[Groups([self::LIST, self::ITEM])]
        public bool $is_public,
        #[ApiProperty(writable: false, description: 'finalized public text documents (without customer) only: the permanent link of this version, /legal/<slug>/<number>')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $public_url,
        #[ApiProperty(writable: false, description: 'finalized public text documents only: the link of the newest version of this short name, /legal/<slug> (shows another version once a newer one is finalized)')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $public_latest_url,
        #[ApiProperty(description: 'quotes and confirmations only: short names of text documents, at most 10, each once. Finalized: the frozen versions [{slug, document_id, number, title, is_public, sha256}] – each is a document of its own, its PDF is GET /api/documents/{document_id}/pdf')]
        #[Groups([self::ITEM])]
        public array $attachments,
        #[Groups([self::ITEM])]
        public ?string $template_id,
        #[Groups([self::LIST, self::ITEM])]
        public string $locale,
        #[Groups([self::ITEM])]
        public ArrayObject $custom,
        #[ApiProperty(writable: false, description: 'true: the template of a recurring document (hidden from lists, never finalized; edit it like a draft)')]
        #[Groups([self::LIST, self::ITEM])]
        public bool $is_template,
        #[ApiProperty(writable: false, description: 'drafts generated from a recurring document: its id')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $recurring_document_id,
        #[ApiProperty(writable: false, description: 'drafts generated from a recurring document: first day of their period (Y-m-d)')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $recurring_period_start,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $source_id,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $cancelled_by_id,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public bool $is_locked,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public bool $is_overdue,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $finalized_at,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $paid_at,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public string $net_total,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public string $tax_total,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public string $gross_total,
        #[ApiProperty(writable: false, description: 'finalized invoices: gross total minus finalized (partial) cancellations, i.e. what is still owed while the invoice is open; null for other documents and drafts')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $open_amount,
        #[ApiProperty(description: 'groups in order: {id, title (null: positions without a heading), positions: [{id, kind (item, optional, text), title, description, quantity, unit_id, unit_price, discount_type (percent, amount or null), discount_value (percent 0–100 or an amount, at most 2 decimals), tax_rate_id, custom}]}; quantities and amounts are decimal strings')]
        #[Groups([self::ITEM])]
        public array $groups,
        #[ApiProperty(writable: false, description: 'computed by the server: lines by position id {net, before_discount, discount, tax_percent, tax_category} (net = before_discount − discount), groups by id {title, net, optional_net}, tax_breakdown, net, tax, gross, optional_net, legal_notes, missing_tax_rate')]
        #[Groups([self::ITEM])]
        public ?array $totals,
        #[ApiProperty(writable: false)]
        #[Groups([self::ITEM])]
        public array $issues,
        #[ApiProperty(writable: false, description: 'custom fields the target type does not use (only in the answer of convert/cancel)')]
        #[Groups([self::ITEM])]
        public array $dropped_fields,
        #[ApiProperty(writable: false, description: 'when a mail of this document was last accepted by the mail server (mail log); null: never sent')]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $last_sent_at,
        #[ApiProperty(writable: false, description: 'item form: the mails of this document, newest first (short form; details: GET /api/mails?document_id=…)')]
        #[Groups([self::ITEM])]
        public array $mails,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $created_at,
        #[ApiProperty(writable: false)]
        #[Groups([self::LIST, self::ITEM])]
        public ?string $updated_at,
    ) {}

    /**
     * @param  DocumentInspector|null  $inspector  given: item form with groups, totals and (drafts) issues
     * @param  list<string>  $droppedFields
     */
    public static function fromModel(Document $document, ?DocumentInspector $inspector = null, array $droppedFields = []): self
    {
        $totals = $inspector?->totals($document)->toArray();

        return new self(
            id: $document->id,
            type: $document->type->value,
            status: $document->status->value,
            number: $document->number,
            date: $document->date->toDateString(),
            customer_id: $document->customer_id,
            customer_name: $document->customer?->name,
            contact_id: $document->contact_id,
            service_date: $document->service_date?->toDateString(),
            service_date_end: $document->service_date_end?->toDateString(),
            due_date: $document->due_date?->toDateString(),
            valid_until: $document->valid_until?->toDateString(),
            intro: (string) $document->intro,
            closing: (string) $document->closing,
            mail_subject: $document->mail_subject,
            mail_body: $document->mail_body,
            title: $document->title,
            body: $document->body,
            slug: $document->slug,
            is_public: (bool) $document->is_public,
            public_url: LegalLinks::versionOf($document),
            public_latest_url: LegalLinks::latestOf($document),
            attachments: $document->isFinalized() ? ($inspector === null ? [] : ($document->snapshot?->data['attachments'] ?? [])) : array_values($document->attachments ?? []),
            template_id: $document->template_id,
            locale: $document->locale,
            custom: new ArrayObject($document->custom ?? []),
            is_template: (bool) $document->is_template,
            recurring_document_id: $document->recurring_document_id,
            recurring_period_start: $document->recurring_period_start?->toDateString(),
            source_id: $document->source_id,
            cancelled_by_id: $document->cancelled_by_id,
            is_locked: $document->isFinalized(),
            is_overdue: StatusMachine::isOverdue($document->type, $document->status, $document->due_date?->toDateString(), now()->toDateString()),
            finalized_at: $document->finalized_at?->toAtomString(),
            paid_at: $document->paid_at?->toAtomString(),
            net_total: (string) $document->net_total,
            tax_total: (string) $document->tax_total,
            gross_total: (string) $document->gross_total,
            open_amount: InvoiceBalance::of($document),
            groups: $inspector === null ? [] : self::groups($document),
            // keyed maps stay JSON objects even when empty
            totals: $totals === null ? null : [...$totals, 'lines' => new ArrayObject($totals['lines']), 'groups' => new ArrayObject($totals['groups'])],
            issues: $inspector === null || $document->isFinalized() ? [] : IssueList::toArray($inspector->issues($document)),
            dropped_fields: $droppedFields,
            last_sent_at: self::lastSentAt($document),
            mails: $inspector === null ? [] : $document->mails()->latest()->orderByDesc('id')->get()->map(fn (SentMail $mail): array => MailResource::short($mail))->all(),
            created_at: $document->created_at?->toAtomString(),
            updated_at: $document->updated_at?->toAtomString(),
        );
    }

    /**
     * Same shape UpdateDraft takes as "groups".
     *
     * @return list<array<string, mixed>>
     */
    private static function groups(Document $document): array
    {
        return $document->groups->map(fn (PositionGroup $group): array => [
            'id' => $group->id,
            'title' => $group->title,
            'positions' => $group->positions->map(fn (Position $position): array => [
                'id' => $position->id,
                'kind' => $position->kind->value,
                'title' => (string) $position->title,
                'description' => (string) $position->description,
                'quantity' => (string) $position->quantity,
                'unit_id' => $position->unit_id,
                'unit_price' => (string) $position->unit_price,
                'discount_type' => $position->discount_type?->value,
                'discount_value' => $position->discount_value === null ? null : (string) $position->discount_value,
                'tax_rate_id' => $position->tax_rate_id,
                'custom' => new ArrayObject($position->custom ?? []),
            ])->values()->all(),
        ])->values()->all();
    }

    /** Lists load it with withMax('mails', 'sent_at'); a single document asks the log. */
    private static function lastSentAt(Document $document): ?string
    {
        $max = array_key_exists('mails_max_sent_at', $document->getAttributes())
            ? $document->getAttribute('mails_max_sent_at')
            : $document->mails()->max('sent_at');

        return $max === null ? null : CarbonImmutable::parse((string) $max)->toAtomString();
    }
}
