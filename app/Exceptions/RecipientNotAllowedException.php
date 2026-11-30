<?php

namespace App\Exceptions;

use App\Support\Text;

/**
 * A token tried to mail an address that is not in the master data of the document's customer (422 at to.<i>):
 * agents must never send documents to strangers (protection against prompt injection).
 */
final class RecipientNotAllowedException extends DomainActionException
{
    /**
     * @param  list<int>  $indexes  positions in "to" that are not allowed
     */
    public function __construct(public readonly array $indexes)
    {
        parent::__construct(Text::t('errors.recipient_not_allowed'));
    }

    public function reason(): string
    {
        return 'recipient_not_allowed';
    }

    /**
     * @return array{violations: list<array{path: string, message: string, code: string}>}
     */
    public function extensions(): array
    {
        return ['violations' => array_map(fn (int $i): array => ['path' => "to.{$i}", 'message' => $this->getMessage(), 'code' => 'recipient_not_allowed'], $this->indexes)];
    }

    public function status(): int
    {
        return 422;
    }
}
