<?php

namespace App\Mcp\Tools;

use App\Actions\CreateRecurringDocument;
use App\ApiResource\RecurringDocumentResource;
use App\Mcp\Output;
use App\Mcp\Schemas;
use App\State\Provider\RecurringDocumentProvider;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('create-recurring-document')]
#[Title('Create recurring document')]
#[Description('Create a plan that generates a draft (offer, confirmation, invoice or text; never a cancellation) on fixed dates: name, interval_months, timing (advance or arrears), start_on, optional end_on. The template is either new (type, optional customer_id) or a copy of from_document_id. The template is a hidden document: fill it with update-document using template_document_id from the answer. Texts, group titles, position names and descriptions may contain {month}, {year} and {period}; each draft replaces them with its service period.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class CreateRecurringDocumentTool extends OpenbillTool
{
    public function __construct(private readonly CreateRecurringDocument $create) {}

    protected function run(Request $request, Actor $actor): Response
    {
        $plan = $this->create->handle($actor, $request->all());

        return Output::json(Output::resource(RecurringDocumentResource::fromModel(RecurringDocumentProvider::query()->findOrFail($plan->id))));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...Schemas::recurringPlan($schema, create: true),
            'type' => $schema->string()->enum(['offer', 'confirmation', 'invoice', 'text'])->description('Type of a new template; not with from_document_id'),
            'customer_id' => $schema->string()->nullable()->description('Customer ID (ULID) of a new template; not with from_document_id'),
            'from_document_id' => $schema->string()->description('Copy this document (not a cancellation) as the template instead of a new one'),
        ];
    }
}
