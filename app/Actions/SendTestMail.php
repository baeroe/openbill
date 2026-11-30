<?php

namespace App\Actions;

use App\Enums\MailKind;
use App\Enums\MailStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Exceptions\MailSendFailedException;
use App\Models\Organization;
use App\Models\SentMail;
use App\Support\Actor;
use App\Support\Text;

/**
 * Settings → "Send test mail" (POST /api/organization/test-mail): a short mail to the reply-to address, sent
 * synchronously (it checks the mail server, not the queue worker), logged as a row of kind test – a failure too.
 */
final class SendTestMail
{
    public function __construct(private readonly DeliverMail $deliver) {}

    /**
     * @throws ActionNotAllowedException|MailSendFailedException
     */
    public function handle(Actor $actor): SentMail
    {
        $replyTo = SendDocument::assertCanSend();
        $envelope = SendDocument::envelope($actor, $replyTo);
        $mail = SentMail::query()->create([
            ...$envelope,
            'kind' => MailKind::Test,
            'to' => [$replyTo],
            'bcc' => [],
            'subject' => Text::t('mail.test.subject'),
            'body' => Text::t('mail.test.body', ['org' => Organization::current()->name, 'mailer' => (string) config('mail.default'), 'from' => $envelope['from']]),
            'attachments' => [],
        ]);

        $mail = $this->deliver->handle($actor, $mail, final: true);
        if ($mail->status !== MailStatus::Sent) {
            throw new MailSendFailedException($mail);
        }

        return $mail;
    }
}
