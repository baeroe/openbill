<?php

namespace App\Mcp\Tools;

use App\ApiResource\RecurringDocumentResource;
use App\Enums\DocumentType;
use App\Mcp\Output;
use App\Mcp\Schemas;
use App\Models\RecurringDocument;
use App\State\Provider\RecurringDocumentProvider;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-recurring-documents')]
#[Title('List recurring documents')]
#[Description('Recurring plans by name: interval, timing, start/end, paused, next runs with their service periods, number of generated drafts, document type and customer of the template. Filters: customer_id, type. Paged with page and per_page. The content of a plan\'s template is a hidden document: read it with get-document and change it with update-document, using template_document_id.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListRecurringDocumentsTool extends OpenbillTool
{
    protected function run(Request $request, Actor $actor): Response
    {
        [$page, $perPage] = self::paging($request);
        /** @var array{customer_id?: string, type?: string} $filters */
        $filters = $request->validate([
            'customer_id' => ['sometimes', 'string'],
            'type' => ['sometimes', Rule::enum(DocumentType::class)],
        ]);
        $plans = RecurringDocumentProvider::query($filters)->paginate(perPage: $perPage, page: $page);

        return Output::json(Output::page(
            $plans,
            fn (RecurringDocument $plan): array => Output::resource(RecurringDocumentResource::fromModel($plan)),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'customer_id' => $schema->string()->description('Customer ID (ULID) of the template'),
            'type' => $schema->string()->enum(['offer', 'confirmation', 'invoice', 'text']),
            ...Schemas::paging($schema),
        ];
    }
}
