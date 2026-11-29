<?php

use App\Actions\CreateRecurringDocument;
use App\Actions\DeleteRecurringDocument;
use App\Actions\DescribeDocumentPage;
use App\Actions\GenerateRecurringDraft;
use App\Models\Customer;
use App\Models\Document;
use App\Models\RecurringDocument;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->travelTo('2026-11-03 08:00'));

function pagePlan(string $timing = 'arrears'): RecurringDocument
{
    return app(CreateRecurringDocument::class)->handle(systemActor(), [
        'name' => 'Monitoring',
        'type' => 'invoice',
        'customer_id' => Customer::factory()->create(['name' => 'Hafenkontor Lindqvist'])->id,
        'interval_months' => 1,
        'timing' => $timing,
        'start_on' => '2026-11-01',
    ]);
}

function describePage(Document $document): array
{
    return app(DescribeDocumentPage::class)->handle(systemActor(), $document);
}

it('renders the list of recurring documents with the customers for the filter', function () {
    $customer = Customer::factory()->create(['name' => 'Studio Nordlicht']);

    $this->actingAs(User::factory()->create())->get("/de/recurring?customer_id={$customer->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('recurring/index')
            ->where('customer_id', $customer->id)
            ->where('customers', [['id' => $customer->id, 'name' => 'Studio Nordlicht']]));
    $this->get('/en/recurring')->assertInertia(fn (Assert $page) => $page->where('customer_id', null));
});

it('describes a template: its plan and documents, no number and none of the document actions', function () {
    $plan = pagePlan();
    $generated = app(GenerateRecurringDraft::class)->handle(systemActor(), $plan->fresh(), now: true);

    $context = describePage(Document::withTemplates()->findOrFail($plan->template_document_id));

    expect($context['next_number'])->toBeNull()
        ->and($context['allowed'])->toBe(['finalize' => false, 'delete' => false, 'duplicate' => false, 'statuses' => [], 'conversions' => [], 'cancel' => false, 'recurring' => true])
        ->and($context['recurring']['plan']->id)->toBe($plan->id)
        ->and($context['recurring']['plan']->next_run_on->toDateString())->toBe('2026-12-01')
        ->and($context['recurring']['documents'])->toBe([['id' => $generated->id, 'number' => null, 'status' => 'draft', 'period_start' => '2026-10-01']])
        ->and($context['recurring_source'])->toBeNull();
});

it('names the plan and period of a generated draft, also after the plan was deleted', function () {
    $plan = pagePlan();
    $generated = app(GenerateRecurringDraft::class)->handle(systemActor(), $plan->fresh(), now: true);

    expect(describePage($generated)['recurring_source'])->toBe([
        'plan_id' => $plan->id,
        'name' => 'Monitoring',
        'template_document_id' => $plan->template_document_id,
        'period_start' => '2026-10-01',
        'period_end' => '2026-10-31',
    ])->and(describePage($generated)['recurring'])->toBeNull();

    app(DeleteRecurringDocument::class)->handle(systemActor(), $plan->fresh());

    expect(describePage($generated->fresh())['recurring_source'])->toMatchArray(['name' => 'Monitoring', 'template_document_id' => null]);
});

it('gives the editor of a template the plan in context.recurring', function () {
    $plan = pagePlan('advance');

    $this->actingAs(User::factory()->create())->get("/en/documents/{$plan->template_document_id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('documents/show')
            ->where('context.next_number', null)
            ->where('context.allowed.finalize', false)
            ->where('context.recurring.plan.id', $plan->id)
            ->where('context.recurring.plan.next_runs.0', ['run_on' => '2026-11-01', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30'])
            ->where('context.recurring.documents', [])
            ->where('context.recurring_source', null));
});
