<?php

namespace App\State\Provider;

use ApiPlatform\Laravel\Eloquent\Paginator;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\RecurringDocumentResource;
use App\Enums\DocumentType;
use App\Models\RecurringDocument;
use App\State\ApiContext;
use App\State\Paginate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** @implements ProviderInterface<RecurringDocumentResource> */
final class RecurringDocumentProvider implements ProviderInterface
{
    /**
     * @return RecurringDocumentResource|Paginator<RecurringDocumentResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object
    {
        if (! $operation instanceof CollectionOperationInterface) {
            return RecurringDocumentResource::fromModel(self::query()->findOrFail((string) $uriVariables['id']));
        }

        $request = ApiContext::request($context);
        $filters = Validator::make($request->query(), [
            'customer_id' => ['sometimes', 'string'],
            'type' => ['sometimes', Rule::enum(DocumentType::class)],
        ])->validate();

        return Paginate::query(self::query($filters), $request, fn (RecurringDocument $plan): RecurringDocumentResource => RecurringDocumentResource::fromModel($plan));
    }

    /**
     * Plans (not deleted) by name, filtered by customer and type of their template – REST and MCP lists.
     *
     * @param  array{customer_id?: string, type?: string}  $filters
     * @return Builder<RecurringDocument>
     */
    public static function query(array $filters = []): Builder
    {
        return RecurringDocument::query()
            ->with(['template.customer' => fn ($customer) => $customer->withTrashed()])
            ->withCount('documents')
            ->when(isset($filters['customer_id']), fn ($query) => $query->whereHas('template', fn ($template) => $template->where('customer_id', $filters['customer_id'])))
            ->when(isset($filters['type']), fn ($query) => $query->whereHas('template', fn ($template) => $template->where('type', $filters['type'])))
            ->orderBy('name')->orderBy('id');
    }
}
