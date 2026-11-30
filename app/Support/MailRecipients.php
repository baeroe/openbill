<?php

namespace App\Support;

use App\Enums\ActorType;
use App\Exceptions\RecipientNotAllowedException;
use App\Models\Contact;
use App\Models\Document;

/**
 * Recipient rule for tokens (spec OPBI-3 5.3): REST and MCP clients may only mail the customer's email, one of its
 * (not deleted) contacts or the reply-to address, compared without case. The session of the UI addresses freely.
 */
final class MailRecipients
{
    /**
     * @param  list<string>  $to
     *
     * @throws RecipientNotAllowedException
     */
    public static function assertAllowed(Actor $actor, ?Document $document, array $to): void
    {
        if ($actor->type !== ActorType::Token) {
            return;
        }
        $allowed = self::allowed($document);
        $refused = array_keys(array_filter($to, fn (string $address): bool => ! in_array(mb_strtolower(trim($address)), $allowed, true)));
        if ($refused !== []) {
            throw new RecipientNotAllowedException($refused);
        }
    }

    /**
     * @return list<string> lower-case addresses
     */
    public static function allowed(?Document $document): array
    {
        $customer = $document?->customer;
        $addresses = [MailSettings::replyTo(), (string) $customer?->email];
        if ($customer !== null) {
            $addresses = [...$addresses, ...Contact::query()->where('customer_id', $customer->id)->pluck('email')->all()];
        }

        return array_values(array_filter(array_map(fn (mixed $a): string => mb_strtolower(trim((string) $a)), $addresses), fn (string $a): bool => $a !== ''));
    }
}
