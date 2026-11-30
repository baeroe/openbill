<?php

namespace App\State\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Actions\RetryMail;
use App\Actions\SendDocument;
use App\ApiResource\MailResource;
use App\Models\Document;
use App\Models\SentMail;
use App\State\ApiContext;
use App\State\Provider\MailProvider;

/**
 * POST /api/documents/{id}/send and /api/mails/{id}/retry – one action each, answering with the queued row (202).
 *
 * @implements ProcessorInterface<mixed, MailResource>
 */
final class MailProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly SendDocument $send,
        private readonly RetryMail $retry,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): MailResource
    {
        $actor = ApiContext::actor($context);
        $id = (string) $uriVariables['id'];

        $mail = $operation->getName() === 'mail_retry'
            ? $this->retry->handle($actor, SentMail::query()->findOrFail($id))
            : $this->send->handle($actor, Document::query()->findOrFail($id), ApiContext::body($context));

        return MailResource::fromModel(MailProvider::query()->findOrFail($mail->id));
    }
}
