<?php

namespace App\Actions;

use App\Enums\DocumentType;
use App\Enums\EventAction;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Document;
use App\Support\Actor;
use App\Support\DocumentCopier;
use App\Support\EventLog;
use Illuminate\Support\Facades\DB;

/** Copy as a new draft dated today, without number, chain or snapshot. Cancellations only come from invoices. */
final class DuplicateDocument
{
    public function __construct(private readonly DocumentCopier $copier) {}

    /**
     * @throws ActionNotAllowedException
     */
    public function handle(Actor $actor, Document $document): Document
    {
        if ($document->type === DocumentType::Cancellation) {
            throw ActionNotAllowedException::duplicateCancellation();
        }

        return DB::transaction(function () use ($actor, $document): Document {
            $copy = $this->copier->copy($document, [
                'date' => now()->toDateString(),
                'created_by' => $actor->userId,
            ]);

            EventLog::record($copy, $actor, EventAction::Duplicated, ['source_id' => $document->id]);

            return $copy;
        });
    }
}
