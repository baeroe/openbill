<?php

use App\Actions\GenerateRecurringDraft;
use App\Enums\DocumentType;
use App\Mcp\Tools\CreateRecurringDocumentTool;
use App\Mcp\Tools\GenerateRecurringDocumentTool;
use App\Mcp\Tools\GetDocumentTool;
use App\Mcp\Tools\ListRecurringDocumentsTool;
use App\Mcp\Tools\UpdateDocumentTool;
use App\Mcp\Tools\UpdateRecurringDocumentTool;
use App\Models\Customer;
use App\Models\RecurringDocument;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-11-29 10:00:00');
    $this->customer = Customer::factory()->create(['name' => 'Hafenkontor Lindqvist']);
});

/** @param  array<string, mixed>  $input */
function createPlanViaMcp(array $input = []): array
{
    return mcpJson(mcpTool(CreateRecurringDocumentTool::class, [
        'name' => 'Monitoring',
        'type' => 'invoice',
        'customer_id' => test()->customer->id,
        'interval_months' => 1,
        'timing' => 'arrears',
        'start_on' => '2026-12-01',
        ...$input,
    ])->assertOk());
}

it('creates a plan whose template is edited with get-document and update-document', function () {
    $plan = createPlanViaMcp();

    expect($plan)->toMatchArray([
        'name' => 'Monitoring', 'type' => 'invoice', 'timing' => 'arrears', 'next_run_on' => '2026-12-01', 'paused' => false, 'generated_count' => 0,
    ])->and($plan['customer']['name'])->toBe('Hafenkontor Lindqvist')
        ->and($plan['next_runs'][0])->toBe(['run_on' => '2026-12-01', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30']);

    mcpTool(UpdateDocumentTool::class, ['id' => $plan['template_document_id'], 'intro' => 'Monitoring {month} {year}'])->assertOk();
    expect(mcpJson(mcpTool(GetDocumentTool::class, ['id' => $plan['template_document_id']])->assertOk()))
        ->toMatchArray(['is_template' => true, 'intro' => 'Monitoring {month} {year}']);
});

it('creates a plan from a document and refuses cancellations and invalid input', function () {
    $source = draft(DocumentType::Offer, [itemRow('Wartung', '1', '90')], ['customer_id' => $this->customer->id]);

    $plan = mcpJson(mcpTool(CreateRecurringDocumentTool::class, [
        'name' => 'Wartung', 'interval_months' => 1, 'timing' => 'advance', 'start_on' => '2026-12-01', 'from_document_id' => $source->id,
    ])->assertOk());

    expect($plan['type'])->toBe('offer')->and($plan['template_document_id'])->not->toBe($source->id);
    mcpTool(CreateRecurringDocumentTool::class, ['name' => 'x', 'type' => 'cancellation', 'interval_months' => 1, 'timing' => 'advance', 'start_on' => '2026-12-01'])
        ->assertHasErrors(['- type: ']);
    mcpTool(CreateRecurringDocumentTool::class, ['type' => 'invoice'])->assertHasErrors(['- interval_months: ', '- start_on: ']);
});

it('lists plans filtered by customer and type, in pages', function () {
    createPlanViaMcp(['name' => 'B mine']);
    createPlanViaMcp(['name' => 'A other', 'customer_id' => Customer::factory()->create()->id]);
    createPlanViaMcp(['name' => 'C offer', 'type' => 'offer']);

    $names = fn (array $args): array => array_column(mcpJson(mcpTool(ListRecurringDocumentsTool::class, $args)->assertOk())['items'], 'name');

    expect($names([]))->toBe(['A other', 'B mine', 'C offer'])
        ->and($names(['customer_id' => $this->customer->id]))->toBe(['B mine', 'C offer'])
        ->and($names(['customer_id' => $this->customer->id, 'type' => 'invoice']))->toBe(['B mine'])
        ->and(mcpJson(mcpTool(ListRecurringDocumentsTool::class, ['per_page' => 2]))['has_more'])->toBeTrue();
    mcpTool(ListRecurringDocumentsTool::class, ['type' => 'bogus'])->assertHasErrors(['- type: ']);
});

it('updates, pauses and resumes a plan and locks the schedule after the first run', function () {
    $plan = createPlanViaMcp();

    expect(mcpJson(mcpTool(UpdateRecurringDocumentTool::class, ['id' => $plan['id'], 'name' => 'Wartung', 'interval_months' => 3, 'paused' => true])->assertOk()))
        ->toMatchArray(['name' => 'Wartung', 'interval_months' => 3, 'paused' => true]);
    expect(mcpJson(mcpTool(UpdateRecurringDocumentTool::class, ['id' => $plan['id'], 'paused' => false])->assertOk()))
        ->toMatchArray(['paused' => false, 'next_run_on' => '2026-12-01']);

    app(GenerateRecurringDraft::class)->handle(systemActor(), RecurringDocument::query()->findOrFail($plan['id']), now: true);

    mcpTool(UpdateRecurringDocumentTool::class, ['id' => $plan['id'], 'timing' => 'advance'])->assertHasErrors(['(reason: recurring_schedule_locked)']);
    mcpTool(UpdateRecurringDocumentTool::class, ['id' => $plan['id'], 'paused' => 'maybe'])->assertHasErrors(['- paused: ']);
    mcpTool(UpdateRecurringDocumentTool::class, ['id' => '01J00000000000000000000000'])->assertHasErrors(['- id: ']);
    expect(mcpJson(mcpTool(UpdateRecurringDocumentTool::class, ['id' => $plan['id'], 'end_on' => '2027-06-30'])->assertOk())['end_on'])->toBe('2027-06-30');
});

it('generates the next draft now and refuses a paused plan', function () {
    $plan = createPlanViaMcp();
    mcpTool(UpdateDocumentTool::class, ['id' => $plan['template_document_id'], 'intro' => 'Monitoring {month} {year}'])->assertOk();

    $draft = mcpJson(mcpTool(GenerateRecurringDocumentTool::class, ['id' => $plan['id']])->assertOk());

    expect($draft)->toMatchArray([
        'type' => 'invoice', 'status' => 'draft', 'is_template' => false, 'recurring_document_id' => $plan['id'],
        'recurring_period_start' => '2026-11-01', 'intro' => 'Monitoring November 2026', 'date' => '2026-11-29',
    ]);

    mcpTool(UpdateRecurringDocumentTool::class, ['id' => $plan['id'], 'paused' => true])->assertOk();
    mcpTool(GenerateRecurringDocumentTool::class, ['id' => $plan['id']])->assertHasErrors(['(reason: recurring_inactive)']);
});

it('generates a draft over HTTP with an mcp token', function () {
    $plan = createPlanViaMcp();

    $result = mcpCall(apiToken(['mcp']), 'generate-recurring-document', ['id' => $plan['id']]);

    expect($result['error'])->toBeFalse()
        ->and($result['data'])->toMatchArray(['status' => 'draft', 'recurring_document_id' => $plan['id'], 'recurring_period_start' => '2026-11-01']);
});
