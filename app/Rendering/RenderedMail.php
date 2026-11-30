<?php

namespace App\Rendering;

use App\Exceptions\MailRenderFailedException;

final readonly class RenderedMail
{
    /**
     * @param  list<array{path: string, line: int|null, message: string}>  $errors  Liquid errors (the part is then empty)
     */
    public function __construct(
        public string $subject,
        public string $body,
        public array $errors,
    ) {}

    /** Sending stops at a Liquid error (422 with path and line). */
    public function orFail(): self
    {
        if ($this->errors !== []) {
            throw new MailRenderFailedException($this->errors);
        }

        return $this;
    }
}
