<?php

namespace App\State\Processor;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Actions\CreateRecurringDocument;
use App\Actions\DeleteRecurringDocument;
use App\Actions\GenerateRecurringDraft;
use App\Actions\PauseRecurringDocument;
use App\Actions\ResumeRecurringDocument;
use App\Actions\UpdateRecurringDocument;
use App\ApiResource\DocumentResource;
use App\ApiResource\RecurringDocumentResource;
use App\Exceptions\ActionNotAllowedException;
use App\Models\RecurringDocument;
use App\State\ApiContext;
use App\State\Provider\DocumentProvider;
use App\State\Provider\RecurringDocumentProvider;
use App\Support\DocumentInspector;

/**
 * POST/PATCH/DELETE /api/recurring-documents and …/{id}/pause|resume|generate – one action each.
 *
 * @implements ProcessorInterface<mixed, RecurringDocumentResource|DocumentResource|null>
 */
final class RecurringDocumentProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CreateRecurringDocument $create,
        private readonly UpdateRecurringDocument $update,
        private readonly DeleteRecurringDocument $delete,
        private readonly PauseRecurringDocument $pause,
        private readonly ResumeRecurringDocument $resume,
        private readonly GenerateRecurringDraft $generate,
        private readonly DocumentInspector $inspector,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): RecurringDocumentResource|DocumentResource|null
    {
        $actor = ApiContext::actor($context);
        $plan = isset($uriVariables['id']) ? RecurringDocument::query()->findOrFail((string) $uriVariables['id']) : null;

        if ($plan === null) {
            return self::resource($this->create->handle($actor, ApiContext::body($context)));
        }
        if ($operation instanceof DeleteOperationInterface) {
            $this->delete->handle($actor, $plan);

            return null;
        }
        if ($operation->getName() === 'recurring_generate') {
            // null only if the period already has a document; the action then moved on to the next run
            $document = $this->generate->handle($actor, $plan, now: true) ?? throw ActionNotAllowedException::recurringInactive();

            return DocumentResource::fromModel(DocumentProvider::load($document->id), $this->inspector);
        }

        return self::resource(match ($operation->getName()) {
            'recurring_pause' => $this->pause->handle($actor, $plan),
            'recurring_resume' => $this->resume->handle($actor, $plan),
            default => $this->update->handle($actor, $plan, ApiContext::body($context)),
        });
    }

    private static function resource(RecurringDocument $plan): RecurringDocumentResource
    {
        return RecurringDocumentResource::fromModel(RecurringDocumentProvider::query()->findOrFail($plan->id));
    }
}
