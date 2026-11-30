<?php

namespace App\Models;

use App\Enums\ComplianceProfile;
use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Row in document_types (primary key = DocumentType value); named *Setting to not clash with the enum. */
class DocumentTypeSetting extends Model
{
    protected $table = 'document_types';

    protected $primaryKey = 'type';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['type'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'profile' => ComplianceProfile::class,
            'payment_term_days' => 'integer',
            'validity_days' => 'integer',
            'attachments' => 'array',
        ];
    }

    /** @return BelongsTo<Template, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    /** @return BelongsTo<TextBlock, $this> */
    public function introBlock(): BelongsTo
    {
        return $this->belongsTo(TextBlock::class, 'default_intro_block_id');
    }

    /** @return BelongsTo<TextBlock, $this> */
    public function closingBlock(): BelongsTo
    {
        return $this->belongsTo(TextBlock::class, 'default_closing_block_id');
    }

    /**
     * Mail subject and text a new draft of this type starts with (text documents are never mailed: none).
     *
     * @return array{mail_subject: string|null, mail_body: string|null}
     */
    public function mailDefaults(DocumentType $type): array
    {
        if ($type === DocumentType::Text) {
            return ['mail_subject' => null, 'mail_body' => null];
        }

        return ['mail_subject' => $this->mail_subject, 'mail_body' => $this->mailBlock?->body];
    }

    /** @return BelongsTo<TextBlock, $this> */
    public function mailBlock(): BelongsTo
    {
        return $this->belongsTo(TextBlock::class, 'default_mail_block_id');
    }
}
