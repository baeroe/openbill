<?php

namespace App\Support;

use App\Models\Organization;

/**
 * Mail comes from the environment (MAIL_*), the reply-to address from the organization (spec OPBI-3 5.6).
 * Nothing here ever exposes credentials.
 */
final class MailSettings
{
    /** A real mailer is set (not log/array), smtp has a host, and MAIL_FROM_ADDRESS is set. */
    public static function configured(): bool
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array', ''], true) || self::from() === '') {
            return false;
        }

        return config("mail.mailers.{$mailer}.transport") !== 'smtp' || (string) config("mail.mailers.{$mailer}.host") !== '';
    }

    public static function from(): string
    {
        return (string) config('mail.from.address');
    }

    /** The reply-to address of the organization, its email when empty; '' when both are empty. */
    public static function replyTo(?Organization $org = null): string
    {
        $org ??= Organization::current();

        return $org->mail_reply_to !== '' ? $org->mail_reply_to : (string) $org->email;
    }
}
