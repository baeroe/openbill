<?php

use App\Models\Customer;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the mail log with its filters, the open entry and the customers', function () {
    $customer = Customer::factory()->create(['name' => 'Studio Nordlicht']);

    $this->actingAs(User::factory()->create())
        ->get("/de/mails?status=failed&kind=test&customer_id={$customer->id}&q=+kunde@example.com+&date_from=2026-11-01&date_to=2026-11-30&mail=01ARZ3NDEKTSV4RRFFQ69G5FAV")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('mails/index')
            ->where('filters', [
                'status' => 'failed', 'kind' => 'test', 'customer_id' => $customer->id, 'q' => 'kunde@example.com',
                'date_from' => '2026-11-01', 'date_to' => '2026-11-30',
            ])
            ->where('mail', '01ARZ3NDEKTSV4RRFFQ69G5FAV')
            ->where('customers', [['id' => $customer->id, 'name' => 'Studio Nordlicht']]));
});

it('drops unknown filter values instead of failing', function () {
    $this->actingAs(User::factory()->create())
        ->get('/en/mails?status=lost&kind=reminder&date_from=yesterday&q=')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['status' => null, 'kind' => null, 'customer_id' => null, 'q' => null, 'date_from' => null, 'date_to' => null])
            ->where('mail', null));
});

it('needs a login', function () {
    $this->get('/en/mails')->assertRedirect('/en/login');
});
