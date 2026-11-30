<?php

namespace App\Actions;

use App\Enums\MailKind;
use App\Enums\MailStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Exceptions\RecipientNotAllowedException;
use App\Jobs\SendMail;
use App\Models\SentMail;
use App\Support\Actor;
use App\Support\MailRecipients;
use Illuminate\Support\Facades\DB;

/**
 * "Send again" (POST /api/mails/{id}/retry): a new row with the frozen content of a failed document mail (not
 * rendered again), retry_of_id pointing at it, and a new job. The failed row stays as it is. Same rights and
 * recipient rule as sending.
 */
final class RetryMail
{
    /**
     * @throws ActionNotAllowedException|RecipientNotAllowedException
     */
    public function handle(Actor $actor, SentMail $mail): SentMail
    {
        if ($mail->status !== MailStatus::Failed || $mail->kind !== MailKind::Document) {
            throw ActionNotAllowedException::mailNotFailed();
        }
        $replyTo = SendDocument::assertCanSend();
        MailRecipients::assertAllowed($actor, $mail->document, $mail->to);

        return DB::transaction(function () use ($actor, $mail, $replyTo): SentMail {
            $row = SentMail::query()->create([
                ...SendDocument::envelope($actor, $replyTo),
                ...$mail->only(['kind', 'document_id', 'to', 'subject', 'body', 'attachments']),
                // "copy to me" follows the reply-to address of today
                'bcc' => $mail->bcc === [] ? [] : [$replyTo],
                'retry_of_id' => $mail->id,
            ]);
            SendMail::dispatch($row->id)->afterCommit();

            return $row;
        });
    }
}
