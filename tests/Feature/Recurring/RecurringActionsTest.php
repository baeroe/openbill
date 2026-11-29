<?php

use App\Actions\CreateRecurringDocument;
use App\Actions\DeleteCustomer;
use App\Actions\DeleteRecurringDocument;
use App\Actions\FinalizeDocument;
use App\Actions\GenerateRecurringDraft;
use App\Actions\PauseRecurringDocument;
use App\Actions\ResumeRecurringDocument;
use App\Actions\UpdateDraft;
use App\Actions\UpdateRecurringDocument;
use App\Contracts\DocumentArchiver;
use App\Enums\DocumentType;
use App\Enums\EventAction;
use App\Enums\FieldScope;
use App\Enums\FieldType;
use App\Exceptions\ActionNotAllowedException;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentTypeSetting;
use App\Models\FieldDefinition;
use App\Models\RecurringDocument;
use App\Support\NullDocumentArchiver;

/**
 * A monthly plan in advance from 2026-11-01 for a new invoice template with placeholders.
 *
 * @param  array<string, mixed>  $input
 */
function monthlyPlan(array $input = []): RecurringDocument
{
    return app(CreateRecurringDocument::class)->handle(systemActor(), [
        'name' => '  Monitoring Hafenkontor ',
        'type' => 'invoice',
        'customer_id' => Customer::factory()->create()->id,
        'interval_months' => 1,
        'timing' => 'advance',
        'start_on' => '2026-11-01',
        ...$input,
    ]);
}

/** Fills the plan's template with texts and one position holding placeholders. */
function withPlaceholders(RecurringDocument $plan): RecurringDocument
{
    $template = $plan->template;
    app(UpdateDraft::class)->handle(systemActor(), $template, [
        'intro' => 'Monitoring for {month} {year}',
        'closing' => 'Period: {period}, {unknown} stays',
        'groups' => [['title' => 'Services {month}', 'positions' => [itemRow('Monitoring {month}', '1', '250', ['description' => 'For {period}'])]]],
    ]);

    return $plan;
}

function generatedFor(RecurringDocument $plan): array
{
    return Document::query()->where('recurring_document_id', $plan->id)->orderBy('recurring_period_start')
        ->pluck('recurring_period_start')->map(fn ($d) => $d->toDateString())->all();
}

it('creates a plan with a new hidden template', function () {
    $plan = monthlyPlan();

    expect($plan->name)->toBe('Monitoring Hafenkontor')
        ->and($plan->next_run_on->toDateString())->toBe('2026-11-01')
        ->and($plan->template->is_template)->toBeTrue()
        ->and($plan->template->type)->toBe(DocumentType::Invoice)
        ->and(Document::query()->count())->toBe(0)
        ->and($plan->template->events()->pluck('action')->all())->toBe([EventAction::Created]);
});

it('creates a plan from any document, also a finalized one or a template', function () {
    app()->bind(DocumentArchiver::class, NullDocumentArchiver::class);
    $invoice = app(FinalizeDocument::class)->handle(systemActor(), draft(DocumentType::Invoice, [itemRow('Hosting', '1', '40')]));
    $plan = app(CreateRecurringDocument::class)->handle(systemActor(), ['name' => 'Hosting', 'from_document_id' => $invoice->id, 'interval_months' => 12, 'timing' => 'arrears', 'start_on' => '2027-01-01']);

    $template = $plan->template()->with('groups.positions')->first();
    expect($template->is_template)->toBeTrue()
        ->and($template->number)->toBeNull()
        ->and($template->finalized_at)->toBeNull()
        ->and($template->customer_id)->toBe($invoice->customer_id)
        ->and($template->groups[0]->positions[0]->title)->toBe('Hosting')
        ->and($template->gross_total)->toBe('47.60');

    $again = app(CreateRecurringDocument::class)->handle(systemActor(), ['name' => 'Hosting 2', 'from_document_id' => $template->id, 'interval_months' => 6, 'timing' => 'advance', 'start_on' => '2027-01-01']);
    expect($again->template->groups()->first()->positions()->first()->title)->toBe('Hosting');
});

it('refuses cancellations as type (422) and as source (409)', function () {
    $errors = validationErrors(fn () => monthlyPlan(['type' => 'cancellation']));
    expect($errors)->toHaveKey('type');

    $cancellation = Document::factory()->type(DocumentType::Cancellation)->create();
    expect(fn () => app(CreateRecurringDocument::class)->handle(systemActor(), [
        'name' => 'X', 'from_document_id' => $cancellation->id, 'interval_months' => 1, 'timing' => 'advance', 'start_on' => '2026-11-01',
    ]))->toThrow(ActionNotAllowedException::class, __('errors.recurring_cancellation'));
    expect(RecurringDocument::query()->count())->toBe(0);
});

it('validates the plan fields', function () {
    $errors = validationErrors(fn () => monthlyPlan(['name' => '  ', 'interval_months' => 25, 'timing' => 'sometimes', 'start_on' => '2026-11-01', 'end_on' => '2026-10-01']));

    expect(array_keys($errors))->toEqualCanonicalizing(['name', 'interval_months', 'timing', 'end_on'])
        ->and(Document::withTemplates()->count())->toBe(0);
});

it('generates a draft dated today with period, due date, placeholders and event', function () {
    $this->travelTo('2026-11-03 08:00');
    $plan = withPlaceholders(monthlyPlan());

    $document = app(GenerateRecurringDraft::class)->handle(systemActor(), $plan)->load('groups.positions');

    expect($document->is_template)->toBeFalse()
        ->and($document->date->toDateString())->toBe('2026-11-03')
        ->and($document->service_date->toDateString())->toBe('2026-11-01')
        ->and($document->service_date_end->toDateString())->toBe('2026-11-30')
        ->and($document->due_date->toDateString())->toBe('2026-11-17')
        ->and($document->recurring_period_start->toDateString())->toBe('2026-11-01')
        ->and($document->intro)->toBe('Monitoring for November 2026')
        ->and($document->closing)->toBe('Period: Nov 1, 2026 – Nov 30, 2026, {unknown} stays')
        ->and($document->groups[0]->title)->toBe('Services November')
        ->and($document->groups[0]->positions[0]->title)->toBe('Monitoring November')
        ->and($document->groups[0]->positions[0]->description)->toBe('For Nov 1, 2026 – Nov 30, 2026')
        ->and($document->gross_total)->toBe('297.50')
        ->and($document->events()->where('action', EventAction::Generated)->value('payload'))
        ->toBe(['recurring_document_id' => $plan->id, 'period_start' => '2026-11-01', 'period_end' => '2026-11-30']);

    $plan->refresh();
    expect($plan->next_run_on->toDateString())->toBe('2026-12-01')
        ->and($plan->last_run_at)->not->toBeNull()
        // the template keeps its placeholders
        ->and($plan->template->intro)->toBe('Monitoring for {month} {year}');
});

it('sets the validity of quotes and replaces placeholders in text fields in the document language', function () {
    $this->travelTo('2026-11-03');
    FieldDefinition::factory()->create(['scope' => FieldScope::Document, 'key' => 'subject', 'type' => FieldType::Text]);
    FieldDefinition::factory()->create(['scope' => FieldScope::Document, 'key' => 'ref', 'type' => FieldType::Select, 'options' => ['{month}']]);
    FieldDefinition::factory()->create(['scope' => FieldScope::Position, 'key' => 'note', 'type' => FieldType::Textarea]);
    $plan = monthlyPlan(['type' => 'offer']);
    app(UpdateDraft::class)->handle(systemActor(), $plan->template, [
        'locale' => 'de',
        'custom' => ['subject' => 'Angebot {month}', 'ref' => '{month}'],
        'groups' => [['title' => null, 'positions' => [itemRow('Wartung', '1', '10', ['custom' => ['note' => 'Zeitraum {period}']])]]],
    ]);

    $document = app(GenerateRecurringDraft::class)->handle(systemActor(), $plan)->load('groups.positions');

    expect($document->valid_until->toDateString())->toBe('2026-12-03')
        ->and($document->due_date)->toBeNull()
        ->and($document->custom)->toBe(['subject' => 'Angebot November', 'ref' => '{month}'])
        ->and($document->groups[0]->positions[0]->custom)->toBe(['note' => 'Zeitraum 01.11.2026 – 30.11.2026']);
});

it('generates each period only once', function () {
    $this->travelTo('2026-11-15');
    $plan = monthlyPlan();

    $this->artisan('app:generate-recurring')->assertSuccessful();
    $this->artisan('app:generate-recurring')->assertSuccessful();
    expect(app(GenerateRecurringDraft::class)->handle(systemActor(), $plan))->toBeNull();

    expect(generatedFor($plan))->toBe(['2026-11-01'])
        ->and($plan->refresh()->next_run_on->toDateString())->toBe('2026-12-01');
});

it('skips a period that already has a document', function () {
    $this->travelTo('2026-11-15');
    $plan = monthlyPlan();
    app(GenerateRecurringDraft::class)->handle(systemActor(), $plan);
    $plan->forceFill(['next_run_on' => '2026-11-01'])->save();

    expect(app(GenerateRecurringDraft::class)->handle(systemActor(), $plan))->toBeNull()
        ->and(generatedFor($plan))->toBe(['2026-11-01'])
        ->and($plan->refresh()->next_run_on->toDateString())->toBe('2026-12-01');
});

it('catches up three missed months, each dated today', function () {
    $plan = monthlyPlan(['start_on' => '2026-08-31']);
    $this->travelTo('2026-10-31');

    $this->artisan('app:generate-recurring')->expectsOutputToContain('3 draft(s) generated')->assertSuccessful();

    expect(generatedFor($plan))->toBe(['2026-08-31', '2026-09-30', '2026-10-31'])
        ->and(Document::query()->where('recurring_document_id', $plan->id)->pluck('date')->map->toDateString()->unique()->all())->toBe(['2026-10-31'])
        ->and($plan->refresh()->next_run_on->toDateString())->toBe('2026-11-30');
});

it('lists due plans without generating on --dry-run', function () {
    $this->travelTo('2026-11-15');
    $plan = monthlyPlan();

    $this->artisan('app:generate-recurring --dry-run')->expectsOutputToContain('Monitoring Hafenkontor')->assertSuccessful();

    expect(generatedFor($plan))->toBe([]);
});

it('records the error of a failing plan and goes on with the next', function () {
    $this->travelTo('2026-11-15');
    $broken = monthlyPlan(['name' => 'Broken']);
    $plan = monthlyPlan(['start_on' => '2026-11-02']);
    // a document type setting that is gone makes the broken plan fail
    $broken->template->forceFill(['type' => DocumentType::Cancellation])->save();
    DocumentTypeSetting::query()->whereKey('cancellation')->delete();

    $this->artisan('app:generate-recurring')->assertFailed();

    expect($broken->refresh()->last_error)->not->toBeNull()
        ->and($broken->next_run_on->toDateString())->toBe('2026-11-01')
        ->and(generatedFor($plan))->toBe(['2026-11-02']);
});

it('does not catch up paused periods after resuming', function () {
    $this->travelTo('2026-11-15');
    $plan = monthlyPlan();
    $this->artisan('app:generate-recurring');
    app(PauseRecurringDocument::class)->handle(systemActor(), $plan);

    $this->travelTo('2027-02-10');
    $this->artisan('app:generate-recurring');
    expect(generatedFor($plan))->toBe(['2026-11-01']);
    expect(fn () => app(GenerateRecurringDraft::class)->handle(systemActor(), $plan, now: true))
        ->toThrow(ActionNotAllowedException::class, __('errors.recurring_inactive'));

    $plan = app(ResumeRecurringDocument::class)->handle(systemActor(), $plan);
    expect($plan->paused_at)->toBeNull()
        ->and($plan->next_run_on->toDateString())->toBe('2027-03-01');

    $this->artisan('app:generate-recurring');
    expect(generatedFor($plan))->toBe(['2026-11-01']);
});

it('generates the next run ahead of time on "generate now"', function () {
    $this->travelTo('2026-10-20');
    $plan = monthlyPlan();

    $document = app(GenerateRecurringDraft::class)->handle(systemActor(), $plan, now: true);

    expect($document->recurring_period_start->toDateString())->toBe('2026-11-01')
        ->and($plan->refresh()->next_run_on->toDateString())->toBe('2026-12-01');
});

it('locks start, interval and timing once something was generated', function () {
    $this->travelTo('2026-11-15');
    $plan = monthlyPlan();
    $update = app(UpdateRecurringDocument::class);

    $plan = $update->handle(systemActor(), $plan, ['start_on' => '2026-11-10', 'interval_months' => 3, 'timing' => 'arrears']);
    expect($plan->next_run_on->toDateString())->toBe('2026-11-10');

    app(GenerateRecurringDraft::class)->handle(systemActor(), $plan);
    // the same values are fine (forms send every field)
    $plan = $update->handle(systemActor(), $plan, ['name' => 'Renamed', 'start_on' => '2026-11-10', 'interval_months' => '3', 'timing' => 'arrears']);
    expect($plan->name)->toBe('Renamed');

    foreach ([['start_on' => '2026-12-01'], ['interval_months' => 1], ['timing' => 'advance']] as $change) {
        expect(fn () => $update->handle(systemActor(), $plan, $change))
            ->toThrow(ActionNotAllowedException::class, __('errors.recurring_schedule_locked'));
    }
});

it('ends a plan with end_on and extends it without catching up', function () {
    $this->travelTo('2026-11-15');
    $plan = monthlyPlan(['end_on' => '2026-12-01']);
    $update = app(UpdateRecurringDocument::class);

    $this->travelTo('2026-12-05');
    $this->artisan('app:generate-recurring');
    expect(generatedFor($plan))->toBe(['2026-11-01', '2026-12-01'])
        ->and($plan->refresh()->next_run_on)->toBeNull();

    $this->travelTo('2027-03-15');
    $plan = $update->handle(systemActor(), $plan, ['end_on' => null]);
    expect($plan->next_run_on->toDateString())->toBe('2027-04-01');

    $plan = $update->handle(systemActor(), $plan, ['end_on' => '2027-03-31']);
    expect($plan->next_run_on)->toBeNull();

    // an extension that ends before the next possible run keeps it ended
    $plan = $update->handle(systemActor(), $plan, ['end_on' => '2027-03-20']);
    expect($plan->next_run_on)->toBeNull();

    expect(validationErrors(fn () => $update->handle(systemActor(), $plan, ['end_on' => '2026-10-01'])))->toHaveKey('end_on');
});

it('deletes plan and template but keeps generated documents', function () {
    app()->bind(DocumentArchiver::class, NullDocumentArchiver::class);
    completeOrganization();
    $this->travelTo('2026-12-05');
    $plan = monthlyPlan();
    app(UpdateDraft::class)->handle(systemActor(), $plan->template, ['groups' => [['title' => null, 'positions' => [itemRow()]]]]);
    $this->artisan('app:generate-recurring');
    [$first, $second] = Document::query()->where('recurring_document_id', $plan->id)->orderBy('recurring_period_start')->get();
    app(FinalizeDocument::class)->handle(systemActor(), $first);
    $templateId = $plan->template_document_id;

    app(DeleteRecurringDocument::class)->handle(systemActor(), $plan);

    expect(RecurringDocument::query()->count())->toBe(0)
        ->and(RecurringDocument::withTrashed()->find($plan->id)->template_document_id)->toBeNull()
        ->and(Document::withTemplates()->find($templateId))->toBeNull()
        ->and($first->refresh()->recurring_document_id)->toBe($plan->id)
        ->and($first->isFinalized())->toBeTrue()
        ->and($second->refresh()->recurring_document_id)->toBe($plan->id);

    $this->artisan('app:generate-recurring --dry-run')->expectsOutputToContain('0 plan(s) due');
});

it('deletes the recurring documents of a deleted customer', function () {
    $this->travelTo('2026-11-15');
    $plan = monthlyPlan();
    $other = monthlyPlan(['name' => 'Other']);
    $this->artisan('app:generate-recurring');
    $templateId = $plan->template_document_id;

    app(DeleteCustomer::class)->handle(systemActor(), $plan->template->customer);

    expect(RecurringDocument::query()->pluck('id')->all())->toBe([$other->id])
        ->and(Document::withTemplates()->find($templateId))->toBeNull()
        ->and(generatedFor($plan))->toBe([])
        ->and(generatedFor($other))->toBe(['2026-11-01']);
});
