<?php

namespace App\Actions;

use App\Enums\ComplianceProfile;
use App\Enums\DocumentType;
use App\Enums\TextBlockKind;
use App\Models\DocumentTypeSetting;
use App\Support\Actor;
use App\Support\DraftInput;
use App\Support\NumberRange;
use App\Support\Text;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UpdateDocumentType
{
    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function handle(Actor $actor, DocumentType $type, array $input): DocumentTypeSetting
    {
        $profiles = in_array($type, [DocumentType::Invoice, DocumentType::Cancellation], true)
            ? [ComplianceProfile::Basic->value, ComplianceProfile::En16931->value]
            : [ComplianceProfile::Basic->value];

        $data = Validator::make($input, [
            'profile' => ['sometimes', Rule::in($profiles)],
            'template_id' => ['sometimes', 'nullable', 'string', Rule::exists('templates', 'id')],
            'default_intro_block_id' => ['sometimes', 'nullable', 'string', Rule::exists('text_blocks', 'id')],
            'default_closing_block_id' => ['sometimes', 'nullable', 'string', Rule::exists('text_blocks', 'id')],
            'mail_subject' => ['sometimes', 'nullable', 'string', 'max:255'],
            'default_mail_block_id' => ['sometimes', 'nullable', 'string', Rule::exists('text_blocks', 'id')->where('kind', TextBlockKind::Mail->value)],
            'payment_term_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'validity_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            ...DraftInput::attachmentRules(),
            'numbering' => ['sometimes', 'array'],
            ...NumberRange::rules('numbering.'),
        ])->validate();

        if ($type === DocumentType::Text) {
            foreach (['mail_subject', 'default_mail_block_id'] as $field) {
                if (($data[$field] ?? null) !== null && $data[$field] !== '') {
                    throw ValidationException::withMessages([$field => [Text::t('errors.mail_not_text')]]);
                }
            }
        }

        if (($data['attachments'] ?? []) !== [] && ! in_array($type, [DocumentType::Offer, DocumentType::Confirmation], true)) {
            throw ValidationException::withMessages(['attachments' => [Text::t('errors.attachments_only_quotes')]]);
        }

        return DB::transaction(function () use ($type, $data): DocumentTypeSetting {
            $setting = DocumentTypeSetting::query()->findOrFail($type->value);
            $setting->fill(Arr::except($data, ['numbering']))->save();

            if (isset($data['numbering'])) {
                NumberRange::document($type)->update($data['numbering'], 'numbering.');
            }

            return $setting;
        });
    }
}
