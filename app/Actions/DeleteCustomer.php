<?php

namespace App\Actions;

use App\Exceptions\ActionNotAllowedException;
use App\Models\Customer;
use App\Models\Document;
use App\Models\RecurringDocument;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;

/**
 * Soft-deletes a customer and deletes its drafts and its recurring documents (plan and template, like
 * DeleteRecurringDocument); refused when finalized documents exist.
 */
final class DeleteCustomer
{
    public function __construct(
        private readonly DeleteDraft $deleteDraft,
        private readonly DeleteRecurringDocument $deleteRecurring,
    ) {}

    /**
     * @throws ActionNotAllowedException
     */
    public function handle(Actor $actor, Customer $customer): void
    {
        if (Document::query()->where('customer_id', $customer->id)->whereNotNull('finalized_at')->exists()) {
            throw ActionNotAllowedException::customerHasFinalizedDocuments();
        }

        DB::transaction(function () use ($actor, $customer): void {
            $templates = Document::withTemplates()->where('customer_id', $customer->id)->where('is_template', true)->pluck('id');
            foreach (RecurringDocument::query()->whereIn('template_document_id', $templates)->get() as $plan) {
                $this->deleteRecurring->handle($actor, $plan);
            }
            foreach (Document::query()->where('customer_id', $customer->id)->get() as $draft) {
                $this->deleteDraft->handle($actor, $draft);
            }
            $customer->delete();
        });
    }
}
