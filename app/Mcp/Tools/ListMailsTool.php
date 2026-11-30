<?php

namespace App\Mcp\Tools;

use App\ApiResource\MailResource;
use App\Mcp\Output;
use App\Mcp\Schemas;
use App\Models\SentMail;
use App\State\Provider\MailProvider;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-mails')]
#[Title('List mails')]
#[Description('The mail log, newest first: status (queued, sent, failed), recipients, subject, document, every failed attempt with its error, the last error, Message-ID and the answer of the mail server. Filters: status, kind (document, test), document_id, customer_id, date_from, date_to, q (recipient or subject). Paged with page and per_page. Typical causes: queued for more than a few minutes = the queue worker is not running; failed with a connection or authentication error = MAIL_* settings of the server (an operator fixes them, then send it again); send-document refused with mail_not_configured = no mail server set up.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListMailsTool extends OpenbillTool
{
    protected function run(Request $request, Actor $actor): Response
    {
        [$page, $perPage] = self::paging($request);
        $mails = MailProvider::query(MailProvider::filters(array_diff_key($request->all(), ['page' => true, 'per_page' => true])))->paginate(perPage: $perPage, page: $page);

        return Output::json(Output::page($mails, fn (SentMail $mail): array => Output::resource(MailResource::fromModel($mail))));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['queued', 'sent', 'failed']),
            'kind' => $schema->string()->enum(['document', 'test']),
            'document_id' => $schema->string()->description('Document ID (ULID)'),
            'customer_id' => $schema->string()->description('Customer ID (ULID) of the document'),
            'date_from' => $schema->string()->description('Created on or after, YYYY-MM-DD'),
            'date_to' => $schema->string()->description('Created on or before, YYYY-MM-DD'),
            'q' => $schema->string()->description('Part of a recipient address or of the subject'),
            ...Schemas::paging($schema),
        ];
    }
}
