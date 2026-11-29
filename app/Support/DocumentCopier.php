<?php

namespace App\Support;

use App\Enums\DocumentStatus;
use App\Models\Document;
use Closure;

/**
 * The one way to copy a document with its groups, positions, discounts and custom fields as a new draft
 * (duplicate, templates of recurring documents and the drafts generated from them). Number, chain,
 * finalize state, author and the recurring link never travel; $attributes sets the rest (e.g. date, is_template).
 */
final class DocumentCopier
{
    private const NEVER_COPIED = [
        'number', 'status', 'source_id', 'cancelled_by_id', 'finalized_at', 'paid_at', 'created_by',
        'is_template', 'recurring_document_id', 'recurring_period_start',
    ];

    public function __construct(private readonly DocumentInspector $inspector) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  (Closure(list<array<string, mixed>>): list<array<string, mixed>>)|null  $rows  changes the group rows before they are written
     */
    public function copy(Document $source, array $attributes, ?Closure $rows = null): Document
    {
        $source->loadMissing('groups.positions');
        $copy = $source->replicate(self::NEVER_COPIED);
        $copy->setRelations([]);
        $copy->forceFill(['status' => DocumentStatus::Draft, 'is_template' => false, ...$attributes])->save();

        $groups = DomainMapper::groupRows(DomainMapper::groups($source));
        GroupWriter::replace($copy, $rows === null ? $groups : $rows($groups));
        $copy->load('groups.positions');
        $this->inspector->applyTotals($copy, $this->inspector->totals($copy));
        $copy->save();

        return $copy;
    }
}
