<?php

namespace App\Mcp\Tools;

use App\Actions\SendDocument;
use App\ApiResource\MailResource;
use App\Enums\TokenAbility;
use App\Exceptions\MissingAbilityException;
use App\Mcp\Output;
use App\Models\Document;
use App\Models\User;
use App\State\Provider\MailProvider;
use App\Support\Actor;
use App\Support\ApiAccess;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('send-document')]
#[Title('Send document by email')]
#[Description('Sends a REAL email to the customer: a finalized quote, order confirmation, invoice or cancellation with its archived PDF, the e-invoice XML and frozen attachments (e.g. terms). Ask the user before sending. The mail is queued and sent by the worker; check it with list-mails. Needs the token ability documents:send. Recipients: "to" may only hold the email of the document\'s customer, of one of its contacts or the reply-to address (reason recipient_not_allowed otherwise); for a new address, add the contact with update-customer first. Without "to": the contact of the document, else the customer. "subject"/"body" replace the stored mail text for this one mail (Liquid like the mail text). Refusals: document_not_finalized, document_type_not_sendable, mail_not_configured, mail_reply_to_missing, mail_render_failed.')]
#[IsDestructive]
#[IsOpenWorld(true)]
final class SendDocumentTool extends OpenbillTool
{
    public function __construct(private readonly SendDocument $send) {}

    protected function run(Request $request, Actor $actor): Response
    {
        $user = $request->user();
        if (! ApiAccess::canSend($user instanceof User ? $user->currentAccessToken() : null)) {
            throw new MissingAbilityException(TokenAbility::DocumentsSend->value);
        }
        $document = self::find($request, Document::class, 'document');
        $mail = $this->send->handle($actor, $document, array_diff_key($request->all(), ['id' => true]));

        return Output::json(Output::resource(MailResource::fromModel(MailProvider::query()->findOrFail($mail->id))));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required()->description('Document ID (ULID) of a finalized document'),
            'to' => $schema->array()->items($schema->string())->description('1 to 10 addresses from the customer\'s master data; default: the contact of the document, else the customer'),
            'subject' => $schema->string()->description('Subject for this mail only (default: the document\'s mail subject)'),
            'body' => $schema->string()->description('Plain text for this mail only (default: the document\'s mail text)'),
            'bcc_self' => $schema->boolean()->description('Blind copy to the reply-to address (default false)'),
        ];
    }
}
