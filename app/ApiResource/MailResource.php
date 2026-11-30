<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Http\Api\ApiMiddleware;
use App\Models\SentMail;
use App\State\Processor\MailProcessor;
use App\State\Provider\MailProvider;

/**
 * A row of the mail log: every mail openbill sends (documents, test mails), immutable, never deleted. Proof for the
 * operator (.eml, Message-ID, answer of the mail server) and troubleshooting for agents (every failed attempt).
 */
#[ApiResource(
    shortName: 'Mail',
    normalizationContext: Normalization::CONTEXT,
    operations: [
        new GetCollection(
            uriTemplate: '/mails',
            middleware: ApiMiddleware::READ,
            provider: MailProvider::class,
            description: 'Newest first.',
            parameters: [
                'status' => new QueryParameter(description: 'queued, sent or failed'),
                'kind' => new QueryParameter(description: 'document or test'),
                'document_id' => new QueryParameter(description: 'document ULID'),
                'customer_id' => new QueryParameter(description: 'customer ULID of the document'),
                'date_from' => new QueryParameter(description: 'created on or after (YYYY-MM-DD)'),
                'date_to' => new QueryParameter(description: 'created on or before (YYYY-MM-DD)'),
                'q' => new QueryParameter(description: 'part of a recipient or of the subject'),
            ],
        ),
        new Get(uriTemplate: '/mails/{id}', middleware: ApiMiddleware::READ, provider: MailProvider::class),
        new Post(
            uriTemplate: '/documents/{id}/send',
            name: 'document_send',
            status: 202,
            middleware: ApiMiddleware::SEND,
            read: false,
            deserialize: false,
            processor: MailProcessor::class,
            description: 'Sends a finalized quote, confirmation, invoice or cancellation by mail (queued, the worker sends it). Body (all optional): to (1–10 addresses; default the email of the document\'s contact, else of the customer), subject and body (this mail only, Liquid), bcc_self (copy to the reply-to address). Tokens need api:write and documents:send and may only send to the customer\'s email, its contacts\' emails or the reply-to address (422 recipient_not_allowed). 409: document_not_finalized, document_type_not_sendable, mail_not_configured, mail_reply_to_missing.',
        ),
        new Post(
            uriTemplate: '/mails/{id}/retry',
            name: 'mail_retry',
            status: 202,
            input: false,
            middleware: ApiMiddleware::SEND,
            read: false,
            deserialize: false,
            processor: MailProcessor::class,
            description: 'Sends a failed document mail again: a new row with the same frozen content and retry_of_id (409 mail_not_failed otherwise).',
        ),
    ],
)]
final class MailResource
{
    /**
     * @param  array{id: string, type: string, number: string|null, customer_id: string|null}|null  $document
     * @param  list<string>  $to
     * @param  list<string>  $bcc
     * @param  list<array{filename: string, kind: string, document_id: string, sha256: string}>  $attachments
     * @param  list<array{at: string, error: string}>  $attempts
     */
    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public string $id,
        #[ApiProperty(description: 'document or test')]
        public string $kind,
        #[ApiProperty(description: 'queued (waiting for the worker), sent (accepted by the mail server) or failed (gave up)')]
        public string $status,
        public ?string $document_id,
        #[ApiProperty(description: 'the document in short form')]
        public ?array $document,
        public string $from,
        public string $from_name,
        public array $to,
        public array $bcc,
        public string $reply_to,
        public string $subject,
        #[ApiProperty(description: 'plain text as sent')]
        public string $body,
        #[ApiProperty(description: 'files as frozen at sending: filename, kind (pdf, xml, attachment), document_id, sha256')]
        public array $attachments,
        #[ApiProperty(description: 'every failed attempt: at, error (credentials never included)')]
        public array $attempts,
        #[ApiProperty(description: 'the last error, null when none')]
        public ?string $error,
        #[ApiProperty(description: 'Message-ID header of the sent mail')]
        public ?string $message_id,
        #[ApiProperty(description: 'answer of the SMTP server to the mail, e.g. "250 2.0.0 Ok: queued as …"')]
        public ?string $server_response,
        #[ApiProperty(description: 'SHA-256 of the stored .eml')]
        public ?string $eml_sha256,
        #[ApiProperty(description: 'download of the mail as sent (GET, same rights); null when no .eml is stored')]
        public ?string $eml_url,
        #[ApiProperty(description: '"Send again": the failed mail this one repeats')]
        public ?string $retry_of_id,
        #[ApiProperty(description: 'user, token or system')]
        public string $actor_type,
        public ?string $user_id,
        public ?string $sent_at,
        public ?string $created_at,
        public ?string $updated_at,
    ) {}

    public static function fromModel(SentMail $mail): self
    {
        $document = $mail->document;

        return new self(
            id: $mail->id,
            kind: $mail->kind->value,
            status: $mail->status->value,
            document_id: $mail->document_id,
            document: $document === null ? null : ['id' => $document->id, 'type' => $document->type->value, 'number' => $document->number, 'customer_id' => $document->customer_id],
            from: $mail->from,
            from_name: $mail->from_name,
            to: $mail->to,
            bcc: $mail->bcc,
            reply_to: $mail->reply_to,
            subject: $mail->subject,
            body: $mail->body,
            attachments: $mail->attachments,
            attempts: $mail->attempts,
            error: $mail->error,
            message_id: $mail->message_id,
            server_response: $mail->server_response,
            eml_sha256: $mail->eml_sha256,
            eml_url: $mail->eml_path === null ? null : "/api/mails/{$mail->id}/eml",
            retry_of_id: $mail->retry_of_id,
            actor_type: $mail->actor_type->value,
            user_id: $mail->user_id,
            sent_at: $mail->sent_at?->toAtomString(),
            created_at: $mail->created_at?->toAtomString(),
            updated_at: $mail->updated_at?->toAtomString(),
        );
    }

    /**
     * Short form for the mails of a document (get-document): what an agent needs to see whether it went out.
     *
     * @return array{id: string, status: string, to: list<string>, subject: string, error: string|null, sent_at: string|null, created_at: string|null}
     */
    public static function short(SentMail $mail): array
    {
        return [
            'id' => $mail->id, 'status' => $mail->status->value, 'to' => $mail->to, 'subject' => $mail->subject,
            'error' => $mail->error, 'sent_at' => $mail->sent_at?->toAtomString(), 'created_at' => $mail->created_at?->toAtomString(),
        ];
    }
}
