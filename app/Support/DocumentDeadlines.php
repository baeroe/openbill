<?php

namespace App\Support;

use App\Enums\DocumentType;
use App\Models\DocumentTypeSetting;
use Carbon\CarbonImmutable;

/** Default due date (invoices: payment term) and validity (quotes) of a new draft dated $date. */
final class DocumentDeadlines
{
    /**
     * @return array{due_date: string|null, valid_until: string|null}
     */
    public static function for(DocumentTypeSetting $setting, DocumentType $type, CarbonImmutable $date): array
    {
        return [
            'due_date' => $type === DocumentType::Invoice && $setting->payment_term_days !== null
                ? $date->addDays($setting->payment_term_days)->toDateString() : null,
            'valid_until' => $type === DocumentType::Offer && $setting->validity_days !== null
                ? $date->addDays($setting->validity_days)->toDateString() : null,
        ];
    }
}
