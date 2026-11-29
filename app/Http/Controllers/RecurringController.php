<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecurringController extends Controller
{
    /** Plans of recurring documents: the rows come from GET /api/recurring-documents (SWR), the customer filter from the URL. */
    public function index(Request $request): Response
    {
        $customerId = $request->query('customer_id');

        return Inertia::render('recurring/index', [
            'customer_id' => is_string($customerId) && $customerId !== '' ? $customerId : null,
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Customer $customer): array => ['id' => $customer->id, 'name' => $customer->name])
                ->all(),
        ]);
    }
}
