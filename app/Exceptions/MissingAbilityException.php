<?php

namespace App\Exceptions;

use App\Support\Text;

/** The token lacks an ability the action needs (403), e.g. documents:send for the MCP tool send-document. */
final class MissingAbilityException extends DomainActionException
{
    public function __construct(public readonly string $ability)
    {
        parent::__construct(Text::t('api.problem.missing_ability', ['rule' => $ability]));
    }

    public function reason(): string
    {
        return 'missing_ability';
    }

    public function status(): int
    {
        return 403;
    }
}
