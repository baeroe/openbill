<?php

namespace App\State\Provider;

use ApiPlatform\Laravel\Eloquent\Paginator;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\MailResource;
use App\Enums\MailKind;
use App\Enums\MailStatus;
use App\Models\SentMail;
use App\State\ApiContext;
use App\State\Paginate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** @implements ProviderInterface<MailResource> */
final class MailProvider implements ProviderInterface
{
    /**
     * @return MailResource|Paginator<MailResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object
    {
        if (! $operation instanceof CollectionOperationInterface) {
            return MailResource::fromModel(self::query()->findOrFail((string) $uriVariables['id']));
        }

        $request = ApiContext::request($context);

        return Paginate::query(self::query(self::filters($request->query())), $request, fn (SentMail $mail): MailResource => MailResource::fromModel($mail));
    }

    /**
     * The filters of GET /api/mails and list-mails.
     *
     * @param  array<string, mixed>  $input
     * @return array{status?: string, kind?: string, document_id?: string, customer_id?: string, date_from?: string, date_to?: string, q?: string}
     */
    public static function filters(array $input): array
    {
        /** @var array{status?: string, kind?: string, document_id?: string, customer_id?: string, date_from?: string, date_to?: string, q?: string} */
        return Validator::make($input, [
            'status' => ['sometimes', Rule::enum(MailStatus::class)],
            'kind' => ['sometimes', Rule::enum(MailKind::class)],
            'document_id' => ['sometimes', 'string', 'max:64'],
            'customer_id' => ['sometimes', 'string', 'max:64'],
            'date_from' => ['sometimes', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'date_format:Y-m-d'],
            'q' => ['sometimes', 'string', 'max:255'],
        ])->validate();
    }

    /**
     * Mails newest first with their document – REST and MCP lists.
     *
     * @param  array{status?: string, kind?: string, document_id?: string, customer_id?: string, date_from?: string, date_to?: string, q?: string}  $filters
     * @return Builder<SentMail>
     */
    public static function query(array $filters = []): Builder
    {
        return SentMail::query()
            ->with('document')
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['kind']), fn ($query) => $query->where('kind', $filters['kind']))
            ->when(isset($filters['document_id']), fn ($query) => $query->where('document_id', $filters['document_id']))
            ->when(isset($filters['customer_id']), fn ($query) => $query->whereHas('document', fn ($document) => $document->where('customer_id', $filters['customer_id'])))
            ->when(isset($filters['date_from']), fn ($query) => $query->where('created_at', '>=', $filters['date_from'].' 00:00:00'))
            ->when(isset($filters['date_to']), fn ($query) => $query->where('created_at', '<=', $filters['date_to'].' 23:59:59'))
            ->when(isset($filters['q']), function ($query) use ($filters) {
                $like = '%'.addcslashes((string) $filters['q'], '%_\\').'%';
                $query->where(fn ($q) => $q->where('subject', 'like', $like)->orWhere('to', 'like', $like));
            })
            ->orderByDesc('created_at')->orderByDesc('id');
    }
}
