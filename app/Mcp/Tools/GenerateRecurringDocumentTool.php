<?php

namespace App\Mcp\Tools;

use App\Actions\GenerateRecurringDraft;
use App\ApiResource\DocumentResource;
use App\Exceptions\ActionNotAllowedException;
use App\Mcp\Output;
use App\Models\RecurringDocument;
use App\State\Provider\DocumentProvider;
use App\Support\Actor;
use App\Support\DocumentInspector;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Name('generate-recurring-document')]
#[Title('Generate recurring draft now')]
#[Description('Generate the draft of the plan\'s next run now (also a future one) instead of waiting for the scheduler: dated today, with the service period of that run and {month}, {year}, {period} replaced; the plan moves on to the following run. Paused or ended plans refuse (reason recurring_inactive). Answers like get-document with the new draft; finalize it with finalize-document after checking.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class GenerateRecurringDocumentTool extends OpenbillTool
{
    public function __construct(
        private readonly GenerateRecurringDraft $generate,
        private readonly DocumentInspector $inspector,
    ) {}

    protected function run(Request $request, Actor $actor): Response
    {
        $plan = self::find($request, RecurringDocument::class, 'recurring_document');
        // null only if the period already has a document; the action then moved on to the next run (as REST)
        $document = $this->generate->handle($actor, $plan, now: true) ?? throw ActionNotAllowedException::recurringInactive();

        return Output::json(Output::resource(DocumentResource::fromModel(DocumentProvider::load($document->id), $this->inspector)));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->string()->required()->description('Recurring document ID (ULID)')];
    }
}
