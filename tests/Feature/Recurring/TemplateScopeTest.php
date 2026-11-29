<?php

use App\Actions\DuplicateDocument;
use App\Actions\PruneUnusedImages;
use App\Actions\RenderPreview;
use App\Enums\DocumentType;
use App\Enums\RecurringTiming;
use App\Mcp\Tools\GetDocumentTool;
use App\Mcp\Tools\ListDocumentsTool;
use App\Mcp\Tools\UpdateDocumentTool;
use App\Models\Document;
use App\Models\RecurringDocument;
use App\Models\User;
use App\Support\DocumentQuery;
use App\Support\Overview;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/** A template of a recurring document (only tests create them directly until the recurring actions exist). */
function recurringTemplate(DocumentType $type = DocumentType::Invoice, array $positions = []): Document
{
    $document = draft($type, $positions === [] ? [itemRow('Monitoring {month}', '1', '250')] : $positions);
    $document->forceFill(['is_template' => true])->save();

    return $document;
}

function recurringPlan(Document $template): RecurringDocument
{
    return RecurringDocument::query()->create([
        'template_document_id' => $template->id,
        'name' => 'Monitoring Hafenkontor',
        'interval_months' => 1,
        'timing' => RecurringTiming::Advance,
        'start_on' => '2026-11-01',
        'next_run_on' => '2026-11-01',
    ]);
}

it('hides templates from every list, count and summary', function () {
    $template = recurringTemplate();
    $normal = draft();
    $today = now()->toDateString();

    expect(Document::query()->pluck('id')->all())->toBe([$normal->id])
        ->and(Document::withTemplates()->pluck('id')->all())->toContain($template->id)
        ->and(DocumentQuery::filtered([], $today)->pluck('id')->all())->toBe([$normal->id])
        ->and(DocumentQuery::counts([], $today))->toMatchArray(['all' => 1, 'invoice' => 1])
        ->and(DocumentQuery::summary(['status' => 'draft'], $today)['count'])->toBe(1);

    $overview = Overview::build(now()->toImmutable());
    expect(collect($overview['attention'])->pluck('id')->all())->toBe([$normal->id])
        ->and($overview['attention_count'])->toBe(1);

    $this->withToken(apiToken());
    $this->getJson('/api/documents', ['Accept' => 'application/json'])->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $normal->id);
    expect(collect($this->getJson('/api/render/sources')->assertOk()->json('documents'))->pluck('id')->all())->toBe([$normal->id]);

    $page = mcpJson(mcpTool(ListDocumentsTool::class)->assertOk());
    expect(collect($page['items'])->pluck('id')->all())->toBe([$normal->id]);
});

it('leaves positions of templates out of the position suggestions (joins filter themselves)', function () {
    recurringTemplate(positions: [itemRow('Monitoring {month}', '1', '250')]);
    draft(DocumentType::Invoice, [itemRow('Hosting', '1', '20')]);

    $this->withToken(apiToken());
    expect(collect($this->getJson('/api/position-suggestions')->assertOk()->json())->pluck('title')->all())->toBe(['Hosting']);
});

it('refuses every lifecycle action on a template with 404', function (string $method, string $path, array $body) {
    $template = recurringTemplate();
    $this->withToken(apiToken());

    $this->json($method, str_replace('{id}', $template->id, $path), $body, ['Accept' => 'application/json'])->assertNotFound();
    $after = Document::withTemplates()->find($template->id);
    expect($after->status->value)->toBe('draft')
        ->and($after->number)->toBeNull()
        ->and(Document::query()->count())->toBe(0); // nothing converted, duplicated or cancelled
})->with([
    'finalize' => ['POST', '/api/documents/{id}/finalize', []],
    'status' => ['POST', '/api/documents/{id}/status', ['status' => 'paid']],
    'convert' => ['POST', '/api/documents/{id}/convert', ['type' => 'confirmation']],
    'duplicate' => ['POST', '/api/documents/{id}/duplicate', []],
    'cancel' => ['POST', '/api/documents/{id}/cancel', []],
    'pdf' => ['GET', '/api/documents/{id}/pdf', []],
    'xml' => ['GET', '/api/documents/{id}/xml', []],
]);

it('reads and edits a template over GET/PATCH, refuses DELETE with 409', function () {
    $template = recurringTemplate();
    $this->withToken(apiToken());

    $this->getJson("/api/documents/{$template->id}", ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('is_template', true)
        ->assertJsonPath('recurring_document_id', null)
        ->assertJsonPath('groups.0.positions.0.title', 'Monitoring {month}');

    $this->patchJson("/api/documents/{$template->id}", ['intro' => 'Leistungen {period}'], ['Content-Type' => 'application/merge-patch+json', 'Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('intro', 'Leistungen {period}')
        ->assertJsonPath('is_template', true);

    $this->deleteJson("/api/documents/{$template->id}")->assertStatus(409)->assertJsonPath('reason', 'template_delete_via_plan');
    expect(Document::withTemplates()->find($template->id))->not->toBeNull();
});

it('reads and edits a template over MCP get-document and update-document', function () {
    $template = recurringTemplate();

    expect(mcpJson(mcpTool(GetDocumentTool::class, ['id' => $template->id])->assertOk())['is_template'])->toBeTrue();
    $updated = mcpJson(mcpTool(UpdateDocumentTool::class, ['id' => $template->id, 'closing' => 'Danke für {month}'])->assertOk());

    expect($updated['closing'])->toBe('Danke für {month}')
        ->and(Document::withTemplates()->find($template->id)->closing)->toBe('Danke für {month}');
});

it('keeps images only a template refers to', function () {
    $image = 'uploads/'.strtolower((string) Str::ulid()).'.svg';
    Storage::disk('local')->put($image, '<svg xmlns="http://www.w3.org/2000/svg" width="4" height="4"/>');
    touch(Storage::disk('local')->path($image), now()->subDays(3)->getTimestamp());
    recurringTemplate()->forceFill(['custom' => ['sketch' => $image]])->save();

    expect(app(PruneUnusedImages::class)->handle(systemActor()))->toBe([])
        ->and(Storage::disk('local')->exists($image))->toBeTrue();
});

it('never copies the template flag or the recurring link when duplicating', function () {
    $plan = recurringPlan(recurringTemplate());
    $generated = draft();
    $generated->forceFill(['recurring_document_id' => $plan->id, 'recurring_period_start' => '2026-11-01'])->save();

    $copy = app(DuplicateDocument::class)->handle(systemActor(), $generated);

    expect($copy->is_template)->toBeFalse()
        ->and($copy->recurring_document_id)->toBeNull()
        ->and($copy->recurring_period_start)->toBeNull()
        ->and($copy->fresh()->recurring_document_id)->toBeNull()
        ->and($generated->fresh()->recurringDocument->is($plan))->toBeTrue()
        ->and($plan->template->is_template)->toBeTrue();
});

it('opens a template in the document editor and previews it', function () {
    $template = recurringTemplate();
    $this->actingAs(User::factory()->create());

    $this->get("/en/documents/{$template->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('documents/show')->where('document_id', $template->id));

    expect(app(RenderPreview::class)->handle(systemActor(), ['document_id' => $template->id])->render->errors)->toBe([]);
});
