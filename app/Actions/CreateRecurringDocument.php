<?php

namespace App\Actions;

use App\Enums\DocumentType;
use App\Enums\EventAction;
use App\Enums\RecurringTiming;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Document;
use App\Models\RecurringDocument;
use App\Support\Actor;
use App\Support\DocumentCopier;
use App\Support\EventLog;
use App\Support\TrimmedInput;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * New recurring plan with its template (a hidden document, spec 5.2): either a new template like CreateDocument
 * (`type`, optional `customer_id`) or a copy of `from_document_id` (any type but cancellation, any status, also a template).
 */
final class CreateRecurringDocument
{
    public function __construct(
        private readonly CreateDocument $createDocument,
        private readonly DocumentCopier $copier,
    ) {}

    /**
     * Rules of the plan fields; UpdateRecurringDocument uses them with "sometimes".
     *
     * @return array<string, list<mixed>>
     */
    public static function planRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'interval_months' => ['required', 'integer', 'between:1,24'],
            'timing' => ['required', Rule::enum(RecurringTiming::class)],
            'start_on' => ['required', 'date_format:Y-m-d'],
            'end_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ActionNotAllowedException|ValidationException
     */
    public function handle(Actor $actor, array $input): RecurringDocument
    {
        $input = TrimmedInput::strings($input, ['name']);
        $data = Validator::make($input, [
            ...self::planRules(),
            'end_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_on'],
            'from_document_id' => ['sometimes', 'required', 'string', Rule::exists('documents', 'id')],
            'type' => ['required_without:from_document_id', 'prohibits:from_document_id', Rule::enum(DocumentType::class)->except([DocumentType::Cancellation])],
            'customer_id' => ['sometimes', 'nullable', 'prohibits:from_document_id', 'string'],
        ])->validate();

        return DB::transaction(function () use ($actor, $data): RecurringDocument {
            if (isset($data['from_document_id'])) {
                $source = Document::withTemplates()->findOrFail($data['from_document_id']);
                if ($source->type === DocumentType::Cancellation) {
                    throw ActionNotAllowedException::recurringCancellation();
                }
                $template = $this->copier->copy($source, [
                    'date' => now()->toDateString(),
                    'created_by' => $actor->userId,
                    'is_template' => true,
                ]);
                EventLog::record($template, $actor, EventAction::Created, ['type' => $template->type->value, 'source_id' => $source->id]);
            } else {
                $template = $this->createDocument->handle($actor, [
                    'type' => $data['type'],
                    ...array_key_exists('customer_id', $data) ? ['customer_id' => $data['customer_id']] : [],
                ]);
                $template->forceFill(['is_template' => true])->save();
            }

            $plan = new RecurringDocument;
            $plan->forceFill([
                'template_document_id' => $template->id,
                'name' => $data['name'],
                'interval_months' => $data['interval_months'],
                'timing' => $data['timing'],
                'start_on' => $data['start_on'],
                'end_on' => $data['end_on'] ?? null,
                'next_run_on' => $data['start_on'],
                'created_by' => $actor->userId,
            ])->save();

            return $plan->refresh();
        });
    }
}
