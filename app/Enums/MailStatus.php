<?php

namespace App\Enums;

/** queued until the job sends it (or gives up): sent and failed are final. */
enum MailStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
}
