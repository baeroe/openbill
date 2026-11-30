<?php

namespace App\Exceptions;

use App\Models\SentMail;
use App\Support\Text;

/** The test mail was refused by the mail server (503); the failed row stays in the mail log. */
final class MailSendFailedException extends DomainActionException
{
    public function __construct(public readonly SentMail $mail)
    {
        parent::__construct(Text::t('errors.mail_send_failed', ['error' => (string) $mail->error]));
    }

    public function reason(): string
    {
        return 'mail_send_failed';
    }

    /**
     * @return array{mail_id: string}
     */
    public function extensions(): array
    {
        return ['mail_id' => $this->mail->id];
    }

    public function status(): int
    {
        return 503;
    }
}
