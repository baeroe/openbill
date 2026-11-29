<?php

namespace App\Mcp\Tools;

use App\Actions\PauseRecurringDocument;
use App\Actions\ResumeRecurringDocument;
use App\Actions\UpdateRecurringDocument;
use App\ApiResource\RecurringDocumentResource;
use App\Mcp\Output;
use App\Mcp\Schemas;
use App\Models\RecurringDocument;
use App\State\Provider\RecurringDocumentProvider;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('update-recurring-document')]
#[Title('Update recurring document')]
#[Description('Change a plan. Only the keys you send change. name and end_on any time; start_on, interval_months and timing only until the first draft was generated (reason recurring_schedule_locked). paused true stops generating; paused false continues with the first run from today, paused periods are not caught up. The content of the template (texts with {month}, {year}, {period}, positions) changes with update-document using template_document_id.')]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class UpdateRecurringDocumentTool extends OpenbillTool
{
    public function __construct(
        private readonly UpdateRecurringDocument $update,
        private readonly PauseRecurringDocument $pause,
        private readonly ResumeRecurringDocument $resume,
    ) {}

    protected function run(Request $request, Actor $actor): Response
    {
        $plan = self::find($request, RecurringDocument::class, 'recurring_document');
        $paused = $request->validate(['paused' => ['sometimes', 'boolean']])['paused'] ?? null;

        $plan = $this->update->handle($actor, $plan, Arr::except($request->all(), ['id', 'paused']));
        if ($paused !== null) {
            $plan = $paused ? $this->pause->handle($actor, $plan) : $this->resume->handle($actor, $plan);
        }

        return Output::json(Output::resource(RecurringDocumentResource::fromModel(RecurringDocumentProvider::query()->findOrFail($plan->id))));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required()->description('Recurring document ID (ULID)'),
            ...Schemas::recurringPlan($schema, create: false),
            'paused' => $schema->boolean()->description('true pauses, false resumes'),
        ];
    }
}
