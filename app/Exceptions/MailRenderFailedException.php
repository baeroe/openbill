<?php

namespace App\Exceptions;

use App\Support\Text;

/** Subject or text of a mail has a Liquid error (422 with path, line and message per error). */
final class MailRenderFailedException extends DomainActionException
{
    /**
     * @param  list<array{path: string, line: int|null, message: string}>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(Text::t('mail.render_failed'));
    }

    public function reason(): string
    {
        return 'mail_render_failed';
    }

    /**
     * @return array{errors: list<array{path: string, line: int|null, message: string}>}
     */
    public function extensions(): array
    {
        return ['errors' => $this->errors];
    }

    public function status(): int
    {
        return 422;
    }
}
