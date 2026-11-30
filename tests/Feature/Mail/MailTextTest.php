<?php

use App\Actions\ConvertDocument;
use App\Actions\CreateDocument;
use App\Actions\CreateRecurringDocument;
use App\Actions\DuplicateDocument;
use App\Actions\FinalizeDocument;
use App\Actions\GenerateRecurringDraft;
use App\Actions\SetDocumentStatus;
use App\Actions\UpdateDocumentType;
use App\Actions\UpdateDraft;
use App\Actions\UpdateOrganization;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\TextBlockKind;
use App\Exceptions\DocumentLockedException;
use App\Exceptions\MailRenderFailedException;
use App\Mcp\Tools\CreateDocumentTool;
use App\Mcp\Tools\GetSettingsTool;
use App\Mcp\Tools\ListTextBlocksTool;
use App\Mcp\Tools\UpdateDocumentTool;
use App\Mcp\Tools\UpdateOrganizationTool;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentTypeSetting;
use App\Models\Organization;
use App\Models\TextBlock;
use App\Rendering\MailRenderer;
use Illuminate\Database\QueryException;

/** A text block of kind mail as the default of the document type, with a default subject. */
function mailDefaults(DocumentType $type, string $subject, string $body): TextBlock
{
    $block = TextBlock::factory()->create(['kind' => TextBlockKind::Mail, 'name' => "Mail {$type->value}", 'body' => $body]);
    DocumentTypeSetting::query()->whereKey($type->value)->update(['mail_subject' => $subject, 'default_mail_block_id' => $block->id]);

    return $block;
}

function mailConfigured(): void
{
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mailpit', 'mail.from.address' => 'billing@example.com']);
}

it('starts a new draft with the mail defaults of its document type', function () {
    mailDefaults(DocumentType::Invoice, 'Invoice {{ document.number }}', 'Hello {{ contact.full_name }}');

    $document = draft(DocumentType::Invoice);

    expect($document->mail_subject)->toBe('Invoice {{ document.number }}')
        ->and($document->mail_body)->toBe('Hello {{ contact.full_name }}')
        ->and(draft(DocumentType::Offer)->mail_body)->toBeNull();
});

it('saves the mail fields of a draft with format checks, and refuses them for text documents', function () {
    $document = app(UpdateDraft::class)->handle(systemActor(), draft(), ['mail_subject' => 'Your invoice', 'mail_body' => 'Text']);

    expect($document->mail_subject)->toBe('Your invoice')
        ->and($document->mail_body)->toBe('Text')
        ->and(validationErrors(fn () => app(UpdateDraft::class)->handle(systemActor(), $document, ['mail_subject' => str_repeat('x', 256), 'mail_body' => str_repeat('x', 20001)])))
        ->toHaveKeys(['mail_subject', 'mail_body']);

    $text = app(CreateDocument::class)->handle(systemActor(), ['type' => 'text']);
    expect(validationErrors(fn () => app(UpdateDraft::class)->handle(systemActor(), $text, ['mail_subject' => 'x'])))->toHaveKey('mail_subject')
        ->and(app(UpdateDraft::class)->handle(systemActor(), $text, ['mail_subject' => null, 'mail_body' => ''])->mail_body)->toBeNull();
});

it('takes mail defaults only for sendable types and blocks of kind mail', function () {
    $intro = TextBlock::factory()->create(['kind' => TextBlockKind::Intro]);
    $mail = TextBlock::factory()->create(['kind' => TextBlockKind::Mail]);

    expect(validationErrors(fn () => app(UpdateDocumentType::class)->handle(systemActor(), DocumentType::Invoice, ['default_mail_block_id' => $intro->id])))->toHaveKey('default_mail_block_id')
        ->and(validationErrors(fn () => app(UpdateDocumentType::class)->handle(systemActor(), DocumentType::Text, ['mail_subject' => 'x'])))->toHaveKey('mail_subject')
        ->and(app(UpdateDocumentType::class)->handle(systemActor(), DocumentType::Invoice, ['default_mail_block_id' => $mail->id, 'mail_subject' => 'Invoice'])->default_mail_block_id)->toBe($mail->id);

    $mail->delete();
    expect(DocumentTypeSetting::query()->findOrFail('invoice')->default_mail_block_id)->toBeNull();
});

it('copies the mail text when duplicating and takes the defaults of the target type when converting', function () {
    mailDefaults(DocumentType::Confirmation, 'Confirmation {{ document.number }}', 'Thank you for your order.');
    $offer = draft(DocumentType::Offer, [], ['mail_subject' => 'Our quote', 'mail_body' => 'Quote text']);

    $copy = app(DuplicateDocument::class)->handle(systemActor(), $offer);
    $accepted = app(SetDocumentStatus::class)->handle(systemActor(), app(FinalizeDocument::class)->handle(systemActor(), $offer), DocumentStatus::Accepted);
    $confirmation = app(ConvertDocument::class)->handle(systemActor(), $accepted, DocumentType::Confirmation)->document;

    expect([$copy->mail_subject, $copy->mail_body])->toBe(['Our quote', 'Quote text'])
        ->and([$confirmation->mail_subject, $confirmation->mail_body])->toBe(['Confirmation {{ document.number }}', 'Thank you for your order.']);
});

it('replaces recurring placeholders in the mail text and keeps Liquid for sending', function () {
    $this->travelTo('2026-11-03 08:00');
    $plan = app(CreateRecurringDocument::class)->handle(systemActor(), [
        'name' => 'Monitoring', 'type' => 'invoice', 'customer_id' => Customer::factory()->create()->id,
        'interval_months' => 1, 'timing' => 'advance', 'start_on' => '2026-11-01',
    ]);
    app(UpdateDraft::class)->handle(systemActor(), $plan->template, ['mail_subject' => 'Monitoring {month} {year} – {{ document.number }}', 'mail_body' => 'For {period}']);

    $document = app(GenerateRecurringDraft::class)->handle(systemActor(), $plan->fresh());

    expect($document->mail_subject)->toBe('Monitoring November 2026 – {{ document.number }}')
        ->and($document->mail_body)->toBe('For Nov 1, 2026 – Nov 30, 2026');
});

it('resolves the mail text document → document type → built-in text of the document language', function () {
    $customer = Customer::factory()->create(['name' => 'Hafenkontor Lindqvist', 'locale' => 'de']);
    Contact::factory()->for($customer)->create(['is_default' => true, 'first_name' => 'Jana', 'last_name' => 'Lindqvist']);
    $document = app(CreateDocument::class)->handle(systemActor(), ['type' => 'invoice', 'customer_id' => $customer->id, 'groups' => [['title' => null, 'positions' => [itemRow()]]]]);
    Organization::current()->forceFill(['name' => 'Studio Nordlicht'])->save();
    $renderer = app(MailRenderer::class);

    $builtIn = $renderer->render($document);
    expect($builtIn->subject)->toBe('Rechnung Entwurf von Studio Nordlicht')
        ->and($builtIn->body)->toStartWith("Guten Tag Jana Lindqvist,\n\nanbei erhalten Sie unsere Rechnung Entwurf über 119,00 €.")
        ->and($builtIn->body)->toEndWith("Viele Grüße\nStudio Nordlicht")
        ->and($builtIn->errors)->toBe([]);

    $document->forceFill(['locale' => 'en'])->save();
    expect($renderer->render($document)->body)->toStartWith("Hello Jana Lindqvist,\n\nplease find attached our invoice");

    mailDefaults(DocumentType::Invoice, 'Type subject', 'Type text for {{ customer.name }}');
    expect([$renderer->render($document)->subject, $renderer->render($document)->body])->toBe(['Type subject', 'Type text for Hafenkontor Lindqvist']);

    $document->forceFill(['mail_subject' => "Own\nsubject  ", 'mail_body' => 'Own text'])->save();
    expect([$renderer->render($document)->subject, $renderer->render($document)->body])->toBe(['Own subject', 'Own text']);
});

it('renders plain text without HTML escaping', function () {
    $document = draft(DocumentType::Invoice, [], ['mail_subject' => '{{ customer.name }}', 'mail_body' => '<b>{{ customer.name }}</b> "x"']);
    $document->customer->forceFill(['name' => 'Müller & Söhne "Nord"'])->save();

    $mail = app(MailRenderer::class)->render($document->fresh());

    expect($mail->subject)->toBe('Müller & Söhne "Nord"')
        ->and($mail->body)->toBe('<b>Müller & Söhne "Nord"</b> "x"');
});

it('reports Liquid errors with path and line, and refuses to send them (422)', function () {
    $document = draft(DocumentType::Invoice, [], ['mail_subject' => 'Fine', 'mail_body' => "Line 1\n{{ customer.name "]);

    $mail = app(MailRenderer::class)->render($document);
    expect($mail->errors)->toHaveCount(1)
        ->and($mail->errors[0])->toMatchArray(['path' => 'mail_body', 'line' => 2])
        ->and($mail->subject)->toBe('Fine');

    try {
        $mail->orFail();
        $this->fail('no exception');
    } catch (MailRenderFailedException $e) {
        expect($e->status())->toBe(422)->and($e->extensions()['errors'][0]['path'])->toBe('mail_body');
    }

    expect(app(MailRenderer::class)->render($document, body: '{% if %}')->errors[0]['path'])->toBe('body');
});

it('locks the mail fields once finalized, in the model and in the database', function () {
    $document = app(FinalizeDocument::class)->handle(systemActor(), draft(DocumentType::Invoice, [], ['mail_body' => 'Text']));

    expect(fn () => app(UpdateDraft::class)->handle(systemActor(), $document, ['mail_body' => 'x']))->toThrow(DocumentLockedException::class)
        ->and(fn () => $document->forceFill(['mail_subject' => 'x'])->save())->toThrow(DocumentLockedException::class)
        ->and(fn () => Document::query()->whereKey($document->id)->update(['mail_body' => 'changed']))->toThrow(QueryException::class)
        ->and(fn () => Document::query()->whereKey($document->id)->update(['mail_subject' => 'changed']))->toThrow(QueryException::class);
});

it('stores the reply-to address of the organization', function () {
    expect(app(UpdateOrganization::class)->handle(systemActor(), ['mail_reply_to' => ' billing@example.com '])->mail_reply_to)->toBe('billing@example.com')
        ->and(validationErrors(fn () => app(UpdateOrganization::class)->handle(systemActor(), ['mail_reply_to' => 'no address'])))->toHaveKey('mail_reply_to');
});

describe('GET /api/documents/{id}/mail-preview', function () {
    beforeEach(fn () => $this->withToken(apiToken()));

    it('shows subject and text of a draft only', function () {
        $document = draft(DocumentType::Invoice, [], ['mail_subject' => 'Invoice for {{ customer.name }}', 'mail_body' => '{{ customer.name']);

        $this->getJson("/api/documents/{$document->id}/mail-preview")
            ->assertOk()
            ->assertJsonPath('subject', 'Invoice for '.$document->customer->name)
            ->assertJsonPath('body', '')
            ->assertJsonPath('to', [])
            ->assertJsonPath('reply_to', null)
            ->assertJsonPath('attachments', [])
            ->assertJsonPath('can_send', false)
            ->assertJsonPath('reason', 'document_not_finalized')
            ->assertJsonPath('errors.0.path', 'mail_body');
    });

    it('shows recipients, reply-to and attachments of a finalized document', function () {
        mailConfigured();
        Organization::current()->forceFill(['name' => 'Studio Nordlicht', 'email' => 'office@example.com', 'mail_reply_to' => ''])->save();
        $document = draft(DocumentType::Invoice);
        $document->customer->forceFill(['email' => 'old@example.com'])->save();
        $finalized = app(FinalizeDocument::class)->handle(systemActor(), $document->fresh());
        // a changed address is no content of the document: the preview takes the current one
        $finalized->customer->forceFill(['email' => 'accounts@example.com'])->save();

        $this->getJson("/api/documents/{$finalized->id}/mail-preview")
            ->assertOk()
            ->assertJsonPath('to', ['accounts@example.com'])
            ->assertJsonPath('reply_to', 'office@example.com')
            ->assertJsonPath('attachments', [['filename' => "{$finalized->number}.pdf", 'kind' => 'pdf']])
            ->assertJsonPath('subject', "Invoice {$finalized->number} from Studio Nordlicht")
            ->assertJsonPath('errors', [])
            ->assertJsonPath('can_send', false)
            ->assertJsonPath('reason', 'sending_not_available');

        config(['mail.default' => 'array']);
        $this->getJson("/api/documents/{$finalized->id}/mail-preview")->assertJsonPath('reason', 'mail_not_configured');
        mailConfigured();
        Organization::current()->forceFill(['email' => ''])->save();
        $this->getJson("/api/documents/{$finalized->id}/mail-preview")->assertJsonPath('reason', 'mail_reply_to_missing');
    });

    it('refuses text documents', function () {
        $text = app(CreateDocument::class)->handle(systemActor(), ['type' => 'text']);

        $this->getJson("/api/documents/{$text->id}/mail-preview")->assertStatus(409)->assertJsonPath('reason', 'document_type_not_sendable');
    });
});

it('knows the mail fields in the MCP tools', function () {
    TextBlock::factory()->create(['kind' => TextBlockKind::Mail, 'name' => 'Friendly']);
    $created = mcpJson(mcpTool(CreateDocumentTool::class, ['type' => 'invoice', 'mail_subject' => 'Invoice {{ document.number }}', 'mail_body' => 'Hello']));
    $updated = mcpJson(mcpTool(UpdateDocumentTool::class, ['id' => $created['id'], 'mail_body' => 'Changed']));
    mcpTool(UpdateOrganizationTool::class, ['mail_reply_to' => 'billing@example.com'])->assertOk();

    expect($created)->toMatchArray(['mail_subject' => 'Invoice {{ document.number }}', 'mail_body' => 'Hello'])
        ->and($updated['mail_body'])->toBe('Changed')
        ->and(mcpJson(mcpTool(GetSettingsTool::class))['organization'])->toMatchArray(['mail_reply_to' => 'billing@example.com', 'mail_configured' => false])
        ->and(mcpJson(mcpTool(GetSettingsTool::class))['document_types'][0])->toHaveKeys(['mail_subject', 'default_mail_block_id'])
        ->and(array_column(mcpJson(mcpTool(ListTextBlocksTool::class, ['kind' => 'mail'])), 'name'))->toBe(['Friendly']);
});
