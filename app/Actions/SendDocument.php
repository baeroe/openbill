<?php

namespace App\Actions;

use App\Enums\DocumentType;
use App\Enums\MailKind;
use App\Enums\MailStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Exceptions\MailRenderFailedException;
use App\Exceptions\RecipientNotAllowedException;
use App\Jobs\SendMail;
use App\Models\Document;
use App\Models\Organization;
use App\Models\SentMail;
use App\Rendering\MailRenderer;
use App\Support\Actor;
use App\Support\MailAttachments;
use App\Support\MailRecipients;
use App\Support\MailSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Sends a finalized document (spec OPBI-3 5.3): renders subject and text, freezes recipients, text and the archived
 * files in a new row of the mail log (queued) and hands it to the job SendMail after the commit. Every call is a
 * new mail; the UI prevents double clicks.
 */
final class SendDocument
{
    public const SENDABLE = [DocumentType::Offer, DocumentType::Confirmation, DocumentType::Invoice, DocumentType::Cancellation];

    public function __construct(private readonly MailRenderer $renderer) {}

    /**
     * @param  array<string, mixed>  $input  to (list of 1–10 addresses), subject, body (this mail only), bcc_self
     *
     * @throws ActionNotAllowedException|ValidationException|RecipientNotAllowedException|MailRenderFailedException
     */
    public function handle(Actor $actor, Document $document, array $input): SentMail
    {
        if (! in_array($document->type, self::SENDABLE, true)) {
            throw ActionNotAllowedException::documentTypeNotSendable();
        }
        if (! $document->isFinalized()) {
            throw ActionNotAllowedException::documentNotFinalized();
        }
        $replyTo = self::assertCanSend();

        /** @var array{to?: list<string>, subject?: string|null, body?: string|null, bcc_self?: bool} $data */
        $data = Validator::make($input, [
            'to' => ['sometimes', 'array', 'list', 'min:1', 'max:10'],
            'to.*' => ['required', 'string', 'max:255', 'email:rfc'],
            'subject' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'bcc_self' => ['sometimes', 'boolean'],
        ])->validate();

        $to = array_map('trim', $data['to'] ?? PreviewMail::recipients($document));
        // no address anywhere: 422 at "to"
        Validator::make(['to' => $to], ['to' => ['required']])->validate();
        MailRecipients::assertAllowed($actor, $document, $to);

        $mail = $this->renderer->render($document, self::given($data['subject'] ?? null), self::given($data['body'] ?? null))->orFail();

        return DB::transaction(function () use ($actor, $document, $to, $data, $replyTo, $mail): SentMail {
            $row = SentMail::query()->create([
                ...self::envelope($actor, $replyTo),
                'kind' => MailKind::Document,
                'document_id' => $document->id,
                'to' => array_values(array_unique($to)),
                'bcc' => ($data['bcc_self'] ?? false) ? [$replyTo] : [],
                'subject' => $mail->subject,
                'body' => $mail->body,
                'attachments' => MailAttachments::of($document),
            ]);
            SendMail::dispatch($row->id)->afterCommit();

            return $row;
        });
    }

    /**
     * Mail is configured and there is a reply-to address (also for retries and test mails).
     *
     * @return string the reply-to address
     *
     * @throws ActionNotAllowedException
     */
    public static function assertCanSend(): string
    {
        if (! MailSettings::configured()) {
            throw ActionNotAllowedException::mailNotConfigured();
        }
        $replyTo = MailSettings::replyTo();
        if ($replyTo === '') {
            throw ActionNotAllowedException::mailReplyToMissing();
        }

        return $replyTo;
    }

    /**
     * The frozen sender, reply-to, actor and the empty delivery columns of a new row.
     *
     * @return array<string, mixed>
     */
    public static function envelope(Actor $actor, string $replyTo): array
    {
        return [
            'status' => MailStatus::Queued,
            'from' => MailSettings::from(),
            'from_name' => (string) config('mail.from.name') !== '' ? (string) config('mail.from.name') : Organization::current()->name,
            'reply_to' => $replyTo,
            'attempts' => [],
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'user_id' => $actor->userId,
        ];
    }

    /** An empty override means: the stored text. */
    private static function given(?string $text): ?string
    {
        return $text === null || trim($text) === '' ? null : $text;
    }
}
