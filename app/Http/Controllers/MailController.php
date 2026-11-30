<?php

namespace App\Http\Controllers;

use App\Enums\MailKind;
use App\Enums\MailStatus;
use App\Models\Customer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MailController extends Controller
{
    /**
     * The mail log: rows come from GET /api/mails (SWR); the filters and the open entry (?mail=) live in the URL.
     * Unknown filter values are dropped instead of failing, like the document list.
     */
    public function index(Request $request): Response
    {
        $text = fn (string $key): ?string => is_string($value = $request->query($key)) && trim($value) !== '' ? trim($value) : null;
        $date = fn (string $key): ?string => ($value = $text($key)) !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;

        return Inertia::render('mails/index', [
            'filters' => [
                'status' => MailStatus::tryFrom((string) $text('status'))?->value,
                'kind' => MailKind::tryFrom((string) $text('kind'))?->value,
                'customer_id' => $text('customer_id'),
                'q' => $text('q'),
                'date_from' => $date('date_from'),
                'date_to' => $date('date_to'),
            ],
            'mail' => $text('mail'),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Customer $customer): array => ['id' => $customer->id, 'name' => $customer->name])
                ->all(),
        ]);
    }
}
