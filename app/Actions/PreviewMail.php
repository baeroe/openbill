<?php

namespace App\Actions;

use App\Enums\DocumentType;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Document;
use App\Rendering\MailRenderer;
use App\Support\Actor;
use App\Support\MailAttachments;
use App\Support\MailSettings;

/**
 * GET /api/documents/{id}/mail-preview: the rendered mail of a document as it is stored (nothing is saved).
 * Drafts: subject and text (with Liquid errors). Finalized: also the suggested recipients (live from the master
 * data), reply-to, the attachments and whether it can be sent.
 */
final class PreviewMail
{
    public function __construct(private readonly MailRenderer $renderer) {}

    /**
     * @return array{to: list<string>, reply_to: string|null, subject: string, body: string, attachments: list<array{filename: string, kind: string}>, can_send: bool, reason: string|null, errors: list<array{path: string, line: int|null, message: string}>}
     *
     * @throws ActionNotAllowedException
     */
    public function handle(Actor $actor, Document $document): array
    {
        if ($document->type === DocumentType::Text) {
            throw ActionNotAllowedException::documentTypeNotSendable();
        }

        $mail = $this->renderer->render($document);
        $preview = ['to' => [], 'reply_to' => null, 'subject' => $mail->subject, 'body' => $mail->body, 'attachments' => [], 'can_send' => false, 'reason' => 'document_not_finalized', 'errors' => $mail->errors];
        if (! $document->isFinalized()) {
            return $preview;
        }

        $replyTo = MailSettings::replyTo();

        return [
            ...$preview,
            'to' => self::recipients($document),
            'reply_to' => $replyTo === '' ? null : $replyTo,
            'attachments' => array_map(fn (array $file): array => ['filename' => $file['filename'], 'kind' => $file['kind']], MailAttachments::of($document)),
            'reason' => match (true) {
                ! MailSettings::configured() => 'mail_not_configured',
                $replyTo === '' => 'mail_reply_to_missing',
                $mail->errors !== [] => 'mail_render_failed',
                // shortcut: sending arrives with OPBI-21 (2/4), which turns this into can_send true
                default => 'sending_not_available',
            },
        ];
    }

    /**
     * Current email of the document's contact, else of its customer, else the addresses of the snapshot: a changed
     * address is no content of the document.
     *
     * @return list<string>
     */
    public static function recipients(Document $document): array
    {
        $snapshot = $document->snapshot->data ?? [];
        foreach ([$document->contact?->email, $document->customer?->email, $snapshot['contact']['email'] ?? null, $snapshot['customer']['email'] ?? null] as $email) {
            if (is_string($email) && trim($email) !== '') {
                return [trim($email)];
            }
        }

        return [];
    }
}
