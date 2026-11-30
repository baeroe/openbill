<?php

namespace App\Enums;

/** What a row of the mail log is (spec OPBI-3 4); reminders follow later. */
enum MailKind: string
{
    case Document = 'document';
    case Test = 'test';
}
