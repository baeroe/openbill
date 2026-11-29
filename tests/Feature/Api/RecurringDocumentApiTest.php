<?php

use App\Enums\DocumentType;
use App\Models\Customer;
use App\Models\Document;
use App\Models\RecurringDocument;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-11-29 10:00:00');
    $this->customer = Customer::factory()->create(['name' => 'Hafenkontor Lindqvist']);
    $this->withToken(apiToken());
});

/** @param  array<string, mixed>  $input */
function createPlanViaApi(array $input = []): array
{
    return test()->postJson('/api/recurring-documents', [
        'name' => 'Monitoring',
        'type' => 'invoice',
        'customer_id' => test()->customer->id,
        'interval_months' => 1,
        'timing' => 'advance',
        'start_on' => '2026-12-01',
        ...$input,
    ])->assertCreated()->json();
}

it('creates a plan with a new template and shows plan fields, customer, type and the next runs', function () {
    $plan = createPlanViaApi(['timing' => 'arrears']);

    expect($plan)->toMatchArray([
        'name' => 'Monitoring',
        'type' => 'invoice',
        'customer' => ['id' => $this->customer->id, 'number' => $this->customer->number, 'name' => 'Hafenkontor Lindqvist'],
        'interval_months' => 1,
        'timing' => 'arrears',
        'start_on' => '2026-12-01',
        'end_on' => null,
        'next_run_on' => '2026-12-01',
        'paused' => false,
        'generated_count' => 0,
        'next_runs' => [
            ['run_on' => '2026-12-01', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30'],
            ['run_on' => '2027-01-01', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31'],
            ['run_on' => '2027-02-01', 'period_start' => '2027-01-01', 'period_end' => '2027-01-31'],
        ],
    ]);

    // the template is edited through the documents API
    $this->getJson("/api/documents/{$plan['template_document_id']}")->assertOk()->assertJsonPath('is_template', true);
    $this->patchJson("/api/documents/{$plan['template_document_id']}", ['intro' => 'For {month}'])->assertOk();
    $this->getJson("/api/recurring-documents/{$plan['id']}")->assertOk()->assertJsonPath('id', $plan['id']);
});

it('creates a plan from a document', function () {
    $source = draft(DocumentType::Offer, [itemRow('Wartung', '1', '90')], ['customer_id' => $this->customer->id]);

    $plan = test()->postJson('/api/recurring-documents', [
        'name' => 'Wartung', 'interval_months' => 1, 'timing' => 'advance', 'start_on' => '2026-12-01', 'from_document_id' => $source->id,
    ])->assertCreated()->json();

    expect($plan['type'])->toBe('offer')->and($plan['customer']['id'])->toBe($this->customer->id)
        ->and($plan['template_document_id'])->not->toBe($source->id);
});

it('lists plans filtered by customer and type', function () {
    $mine = createPlanViaApi(['name' => 'B mine']);
    createPlanViaApi(['name' => 'A other', 'customer_id' => Customer::factory()->create()->id]);
    createPlanViaApi(['name' => 'C offer', 'type' => 'offer']);

    $names = fn (string $query): array => array_column($this->getJson("/api/recurring-documents{$query}")->assertOk()->json(), 'name');

    expect($names(''))->toBe(['A other', 'B mine', 'C offer'])
        ->and($names("?customer_id={$this->customer->id}"))->toBe(['B mine', 'C offer'])
        ->and($names("?customer_id={$this->customer->id}&type=invoice"))->toBe(['B mine']);
    $this->getJson('/api/recurring-documents?type=bogus')->assertUnprocessable();
    expect($mine['id'])->not->toBeEmpty();
});

it('changes, pauses and resumes a plan', function () {
    $plan = createPlanViaApi();

    $this->patchJson("/api/recurring-documents/{$plan['id']}", ['name' => 'Wartung', 'interval_months' => 3])
        ->assertOk()->assertJsonPath('name', 'Wartung')->assertJsonPath('interval_months', 3);
    $this->postJson("/api/recurring-documents/{$plan['id']}/pause")->assertOk()->assertJsonPath('paused', true);
    $this->postJson("/api/recurring-documents/{$plan['id']}/resume")->assertOk()->assertJsonPath('paused', false)
        ->assertJsonPath('next_run_on', '2026-12-01');
});

it('generates a draft now and answers with the document', function () {
    $plan = createPlanViaApi();

    $document = $this->postJson("/api/recurring-documents/{$plan['id']}/generate")->assertCreated()->json();

    expect($document)->toMatchArray([
        'type' => 'invoice', 'status' => 'draft', 'is_template' => false, 'date' => '2026-11-29',
        'recurring_document_id' => $plan['id'], 'recurring_period_start' => '2026-12-01',
        'service_date' => '2026-12-01', 'service_date_end' => '2026-12-31',
    ]);
    $this->getJson("/api/recurring-documents/{$plan['id']}")
        ->assertJsonPath('generated_count', 1)->assertJsonPath('next_run_on', '2027-01-01');
});

it('answers errors of the actions as problem details', function () {
    $plan = createPlanViaApi();
    $cancellation = Document::factory()->create(['type' => DocumentType::Cancellation]);

    $this->postJson('/api/recurring-documents', ['name' => 'X', 'interval_months' => 30, 'timing' => 'monthly', 'start_on' => 'soon', 'type' => 'invoice'])
        ->assertUnprocessable()->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('violations.0.path', 'interval_months');
    $this->postJson('/api/recurring-documents', ['name' => 'X', 'interval_months' => 1, 'timing' => 'advance', 'start_on' => '2026-12-01', 'from_document_id' => $cancellation->id])
        ->assertStatus(409)->assertJsonPath('reason', 'recurring_cancellation');

    $this->postJson("/api/recurring-documents/{$plan['id']}/generate")->assertCreated();
    $this->patchJson("/api/recurring-documents/{$plan['id']}", ['interval_months' => 3])
        ->assertStatus(409)->assertHeader('Content-Type', 'application/problem+json')->assertJsonPath('reason', 'recurring_schedule_locked');

    $this->postJson("/api/recurring-documents/{$plan['id']}/pause")->assertOk();
    $this->postJson("/api/recurring-documents/{$plan['id']}/generate")
        ->assertStatus(409)->assertJsonPath('reason', 'recurring_inactive');
});

it('deletes a plan with its template, keeps generated documents and answers 404 afterwards', function () {
    $plan = createPlanViaApi();
    $generated = $this->postJson("/api/recurring-documents/{$plan['id']}/generate")->json('id');

    $this->deleteJson("/api/recurring-documents/{$plan['id']}")->assertNoContent();

    expect(RecurringDocument::withTrashed()->find($plan['id'])?->trashed())->toBeTrue()
        ->and(Document::withTemplates()->whereKey($plan['template_document_id'])->exists())->toBeFalse()
        ->and(Document::query()->find($generated))->not->toBeNull();
    $this->getJson("/api/recurring-documents/{$plan['id']}")->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
    $this->patchJson("/api/recurring-documents/{$plan['id']}", ['name' => 'Y'])->assertNotFound();
    $this->postJson("/api/recurring-documents/{$plan['id']}/generate")->assertNotFound();
    $this->deleteJson("/api/recurring-documents/{$plan['id']}")->assertNotFound();
    expect($this->getJson('/api/recurring-documents')->json())->toBe([]);
});

it('keeps null fields of a plan', function () {
    $plan = createPlanViaApi(['customer_id' => null]);

    expect($this->getJson("/api/recurring-documents/{$plan['id']}", ['Accept' => 'application/ld+json'])->json())
        ->toHaveKeys(['end_on', 'customer', 'paused_at', 'last_run_at', 'last_error'])
        ->and($plan['customer'])->toBeNull();
});

it('lists the endpoints in the OpenAPI document', function () {
    $paths = $this->get('/api/docs.jsonopenapi')->assertOk()->json('paths');

    expect($paths)->toHaveKeys([
        '/api/recurring-documents', '/api/recurring-documents/{id}', '/api/recurring-documents/{id}/pause',
        '/api/recurring-documents/{id}/resume', '/api/recurring-documents/{id}/generate',
    ]);
});
