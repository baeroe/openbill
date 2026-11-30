<?php

use App\Actions\CreateDocument;
use App\Actions\DeliverMail;
use App\Actions\FinalizeDocument;
use App\Actions\RetryMail;
use App\Actions\SendDocument;
use App\Enums\DocumentType;
use App\Enums\EventAction;
use App\Enums\MailStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Exceptions\MailRenderFailedException;
use App\Jobs\SendMail;
use App\Mcp\Tools\GetDocumentTool;
use App\Mcp\Tools\ListMailsTool;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\Organization;
use App\Models\SentMail;
use App\Models\User;
use App\Support\Actor;
use App\Support\Overview;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

beforeEach(function () {
    mailConfigured();
    Organization::current()->forceFill(['name' => 'Studio Nordlicht', 'email' => 'office@example.com', 'mail_reply_to' => 'billing-replies@example.com'])->save();
    Queue::fake();
});

/** A finalized invoice for a customer with a contact (ida@example.com) and its own address (accounts@example.com). */
function sentInvoice(): Document
{
    $customer = Customer::factory()->create(['email' => 'accounts@example.com']);
    $contact = Contact::factory()->create(['customer_id' => $customer->id, 'email' => 'ida@example.com', 'first_name' => 'Ida', 'last_name' => 'Lindqvist']);
    $document = draft(DocumentType::Invoice, [], ['customer_id' => $customer->id, 'contact_id' => $contact->id, 'mail_subject' => 'Invoice {{ document.number }} & more']);

    return app(FinalizeDocument::class)->handle(systemActor(), $document);
}

/** Runs the queued job of $mail with the array mailer (what the worker would do). */
function runMailJob(SentMail $mail): SentMail
{
    config(['mail.default' => 'array']);
    Mail::forgetMailers();
    (new SendMail($mail->id))->handle(app(DeliverMail::class));

    return $mail->fresh();
}

/** A mailer whose transport always fails with a message that contains the SMTP password. */
function brokenMailer(): void
{
    config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'broken'], 'mail.mailers.smtp.password' => 'hunter2-secret']);
    Mail::extend('broken', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Expected response code "235" but got "535 auth failed for hunter2-secret".');
        }

        public function __toString(): string
        {
            return 'broken://';
        }
    });
    Mail::forgetMailers();
}

describe('SendDocument', function () {
    it('freezes recipients, rendered text and archived files in a queued row and dispatches the job after the commit', function () {
        $document = sentInvoice();

        $mail = app(SendDocument::class)->handle(systemActor(), $document, ['bcc_self' => true]);

        $pdf = $document->files()->where('kind', 'pdf')->firstOrFail();
        expect($mail->status)->toBe(MailStatus::Queued)
            ->and($mail->to)->toBe(['ida@example.com'])
            ->and($mail->bcc)->toBe(['billing-replies@example.com'])
            ->and($mail->reply_to)->toBe('billing-replies@example.com')
            ->and($mail->from)->toBe('billing@example.com')
            // plain text: & stays &
            ->and($mail->subject)->toBe("Invoice {$document->number} & more")
            ->and($mail->body)->toContain('Ida Lindqvist')
            ->and($mail->attachments)->toBe([['filename' => "{$document->number}.pdf", 'kind' => 'pdf', 'document_id' => $document->id, 'sha256' => $pdf->sha256]]);
        Queue::assertPushed(SendMail::class, fn (SendMail $job): bool => $job->mailId === $mail->id && $job->afterCommit === true);
    });

    it('falls back to the customer address and refuses a document without any address', function () {
        $document = sentInvoice();
        Contact::query()->whereKey($document->contact_id)->update(['email' => '']);

        expect(app(SendDocument::class)->handle(systemActor(), $document->fresh(), [])->to)->toBe(['accounts@example.com']);

        // no current address left: the ones frozen in the snapshot (contact first)
        $document->customer->forceFill(['email' => ''])->save();
        expect(app(SendDocument::class)->handle(systemActor(), $document->fresh(), [])->to)->toBe(['ida@example.com']);

        $bare = app(FinalizeDocument::class)->handle(systemActor(), draft(input: ['customer_id' => Customer::factory()->create(['email' => ''])->id]));
        expect(validationErrors(fn () => app(SendDocument::class)->handle(systemActor(), $bare, [])))->toHaveKey('to');
    });

    it('takes subject and text for this mail only', function () {
        $document = sentInvoice();

        $mail = app(SendDocument::class)->handle(systemActor(), $document, ['to' => ['other@example.com'], 'subject' => 'Re: {{ document.number }}', 'body' => 'Hi']);

        expect($mail->subject)->toBe("Re: {$document->number}")->and($mail->body)->toBe('Hi')->and($mail->to)->toBe(['other@example.com'])
            ->and($document->fresh()->mail_subject)->toBe('Invoice {{ document.number }} & more');
    });

    it('refuses drafts, text documents, missing configuration and a missing reply-to address', function () {
        $reason = function (Closure $run): string {
            try {
                $run();
            } catch (ActionNotAllowedException $e) {
                return $e->reason();
            }

            return 'none';
        };
        $send = fn (Document $document) => app(SendDocument::class)->handle(systemActor(), $document, []);
        $document = sentInvoice();
        $text = app(FinalizeDocument::class)->handle(systemActor(), app(CreateDocument::class)->handle(systemActor(), ['type' => 'text', 'title' => 'T', 'body' => 'B']));

        expect($reason(fn () => $send(draft())))->toBe('document_not_finalized')
            ->and($reason(fn () => $send($text)))->toBe('document_type_not_sendable');

        config(['mail.default' => 'log']);
        expect($reason(fn () => $send($document)))->toBe('mail_not_configured');
        mailConfigured();
        config(['mail.from.address' => '']);
        expect($reason(fn () => $send($document)))->toBe('mail_not_configured');
        mailConfigured();
        Organization::current()->forceFill(['email' => '', 'mail_reply_to' => ''])->save();
        expect($reason(fn () => $send($document)))->toBe('mail_reply_to_missing');
        Queue::assertNothingPushed();
    });

    it('validates the input and fails on a Liquid error with 422', function () {
        $document = sentInvoice();

        expect(validationErrors(fn () => app(SendDocument::class)->handle(systemActor(), $document, ['to' => ['no-address'], 'subject' => str_repeat('x', 256)])))
            ->toHaveKeys(['to.0', 'subject'])
            ->and(validationErrors(fn () => app(SendDocument::class)->handle(systemActor(), $document, ['to' => array_fill(0, 11, 'a@example.com')])))->toHaveKey('to');
        expect(fn () => app(SendDocument::class)->handle(systemActor(), $document, ['body' => '{% if %}']))->toThrow(MailRenderFailedException::class);
    });

    it('freezes the attachments of a quote with their SHA', function () {
        $terms = app(FinalizeDocument::class)->handle(systemActor(), app(CreateDocument::class)->handle(systemActor(), ['type' => 'text', 'title' => 'Terms', 'body' => 'Terms', 'slug' => 'agb']));
        $offer = app(FinalizeDocument::class)->handle(systemActor(), draft(DocumentType::Offer, input: ['attachments' => ['agb']]));
        $offer->customer->forceFill(['email' => 'accounts@example.com'])->save();

        $mail = app(SendDocument::class)->handle(systemActor(), $offer->fresh(), []);

        $termsPdf = $terms->files()->where('kind', 'pdf')->firstOrFail();
        expect($mail->attachments[1])->toBe(['filename' => "agb-{$terms->number}.pdf", 'kind' => 'attachment', 'document_id' => $terms->id, 'sha256' => $termsPdf->sha256]);

        $sent = runMailJob($mail);
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        expect($sent->status)->toBe(MailStatus::Sent)
            ->and(array_map(fn ($part) => $part->getFilename(), $message->getAttachments()))->toBe(["{$offer->number}.pdf", "agb-{$terms->number}.pdf"]);
    });
});

describe('the job', function () {
    it('sends exactly the frozen mail, keeps the .eml with its SHA, the Message-ID and records the event', function () {
        $document = sentInvoice();
        $mail = app(SendDocument::class)->handle(systemActor(), $document, ['bcc_self' => true]);

        $sent = runMailJob($mail);

        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first();
        $email = $message->getOriginalMessage();
        $eml = Storage::disk('archive')->get((string) $sent->eml_path);
        $pdf = $document->files()->where('kind', 'pdf')->firstOrFail();
        expect($sent->status)->toBe(MailStatus::Sent)
            ->and($sent->sent_at)->not->toBeNull()
            ->and($sent->eml_path)->toBe('mails/'.$mail->created_at->format('Y')."/{$mail->id}.eml")
            ->and($sent->eml_sha256)->toBe(hash('sha256', $eml))
            ->and($sent->message_id)->not->toBeEmpty()
            ->and($eml)->toContain("Message-ID: <{$sent->message_id}>")
            ->and(array_map(fn ($a) => $a->getAddress(), $email->getTo()))->toBe(['ida@example.com'])
            ->and(array_map(fn ($a) => $a->getAddress(), $email->getReplyTo()))->toBe(['billing-replies@example.com'])
            ->and(array_map(fn ($a) => $a->getAddress(), $email->getBcc()))->toBe(['billing-replies@example.com'])
            ->and($email->getFrom()[0]->getAddress())->toBe('billing@example.com')
            ->and($email->getSubject())->toBe($mail->subject)
            ->and($email->getTextBody())->toBe($mail->body)
            ->and($email->getHtmlBody())->toBeNull()
            ->and(hash('sha256', $email->getAttachments()[0]->getBody()))->toBe($pdf->sha256);

        $event = $document->events()->where('action', EventAction::Sent)->sole();
        expect($event->payload)->toMatchArray(['mail_id' => $mail->id, 'to' => ['ida@example.com'], 'message_id' => $sent->message_id]);

        // a second run (at-least-once delivery of the job) does nothing
        (new SendMail($mail->id))->handle(app(DeliverMail::class));
        expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
    });

    it('reads the acceptance of the SMTP server from the dialogue', function () {
        expect(DeliverMail::serverResponse("> DATA\n< 354 End data with <CR><LF>.<CR><LF>\n> .\n< 250 2.0.0 Ok: queued as 4F3D\n> QUIT\n< 221 Bye"))
            ->toBe('250 2.0.0 Ok: queued as 4F3D')
            ->and(DeliverMail::serverResponse("[2026-11-30T15:26:01.836520Z] < 354 Start mail input\n[2026-11-30T15:26:01.888555Z] < 250 2.0.0 Ok: queued as 2jqOP\n"))
            ->toBe('250 2.0.0 Ok: queued as 2jqOP')
            ->and(DeliverMail::serverResponse(''))->toBeNull();
    });

    it('keeps every failed attempt without the password and gives up after the last try', function () {
        $document = sentInvoice();
        $mail = app(SendDocument::class)->handle(systemActor(), $document, []);
        brokenMailer();

        $job = new SendMail($mail->id);
        $last = null;
        foreach (range(1, 3) as $try) {
            try {
                $job->handle(app(DeliverMail::class));
            } catch (TransportException $e) {
                $last = $e;
            }
        }
        $job->failed($last);

        $failed = $mail->fresh();
        expect($job->tries)->toBe(3)
            ->and($job->backoff())->toBe([60, 300, 900])
            ->and($failed->status)->toBe(MailStatus::Failed)
            ->and($failed->attempts)->toHaveCount(3)
            ->and($failed->error)->toContain('535 auth failed for ***')
            ->and(json_encode($failed->attempts))->not->toContain('hunter2')
            ->and($document->events()->where('action', EventAction::SendFailed)->sole()->payload)->toMatchArray(['mail_id' => $mail->id, 'error' => $failed->error]);
    });

    it('fails at once when an archived attachment no longer matches its SHA', function () {
        $document = sentInvoice();
        $mail = app(SendDocument::class)->handle(systemActor(), $document, []);
        $pdf = $document->files()->where('kind', 'pdf')->firstOrFail();
        Storage::disk('archive')->put($pdf->path, 'tampered');

        $failed = runMailJob($mail);

        expect($failed->status)->toBe(MailStatus::Failed)
            ->and($failed->attempts)->toHaveCount(1)
            ->and($failed->error)->toStartWith('Archive corrupted')
            ->and(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(0);
    });
});

describe('retry', function () {
    it('queues a new row with the frozen content and retry_of_id; the failed row stays', function () {
        $document = sentInvoice();
        $mail = app(SendDocument::class)->handle(systemActor(), $document, ['body' => 'Frozen text']);
        brokenMailer();
        app(DeliverMail::class)->handle(systemActor(), $mail, final: true);
        mailConfigured();

        $retry = app(RetryMail::class)->handle(systemActor(), $mail->fresh());

        expect($retry->retry_of_id)->toBe($mail->id)
            ->and($retry->status)->toBe(MailStatus::Queued)
            ->and($retry->only(['to', 'subject', 'body', 'attachments', 'document_id']))->toBe($mail->fresh()->only(['to', 'subject', 'body', 'attachments', 'document_id']))
            ->and($mail->fresh()->status)->toBe(MailStatus::Failed);
        Queue::assertPushed(SendMail::class, fn (SendMail $job): bool => $job->mailId === $retry->id);
        expect(fn () => app(RetryMail::class)->handle(systemActor(), $retry))->toThrow(ActionNotAllowedException::class);
    });
});

describe('the log is immutable', function () {
    it('refuses changes of content, changes of finished rows and deletes in the model', function () {
        $mail = testMailRow(['status' => MailStatus::Queued]);

        expect(fn () => $mail->forceFill(['subject' => 'Other'])->save())->toThrow(LogicException::class);
        $mail->refresh()->forceFill(['status' => MailStatus::Sent])->save();
        expect(fn () => $mail->forceFill(['error' => 'x'])->save())->toThrow(LogicException::class)
            ->and(fn () => $mail->refresh()->delete())->toThrow(LogicException::class);
    });

    it('refuses the same in the database, past the model', function () {
        $queued = testMailRow(['status' => MailStatus::Queued]);
        $sent = testMailRow(['status' => MailStatus::Sent]);

        expect(fn () => DB::table('mails')->where('id', $queued->id)->update(['body' => 'Other']))->toThrow(QueryException::class)
            ->and(fn () => DB::table('mails')->where('id', $sent->id)->update(['error' => 'x']))->toThrow(QueryException::class)
            ->and(fn () => DB::table('mails')->where('id', $queued->id)->delete())->toThrow(QueryException::class)
            ->and(DB::table('mails')->where('id', $queued->id)->update(['attempts' => '[]', 'error' => 'x']))->toBe(1);
    });
});

describe('REST', function () {
    it('sends with documents:send and api:write, refuses tokens without it', function () {
        $document = sentInvoice();

        $this->withToken(apiToken(['api:read', 'api:write']))->postJson("/api/documents/{$document->id}/send")->assertForbidden();
        forgetApiAuth();
        $this->withToken(apiToken(['documents:send']))->postJson("/api/documents/{$document->id}/send")->assertForbidden();
        forgetApiAuth();
        $response = $this->withToken(apiToken(['api:write', 'documents:send']))->postJson("/api/documents/{$document->id}/send", ['to' => ['IDA@example.com']]);

        $response->assertStatus(202)->assertJsonPath('status', 'queued')->assertJsonPath('to', ['IDA@example.com'])->assertJsonPath('actor_type', 'token');
        Queue::assertPushed(SendMail::class);
    });

    it('lets tokens mail only the customer, its contacts and the reply-to address; the session mails anyone', function () {
        $document = sentInvoice();
        $foreign = Contact::factory()->create(['email' => 'stranger@example.com']);
        Contact::factory()->create(['customer_id' => $document->customer_id, 'email' => 'gone@example.com'])->delete();
        $token = apiToken(['api:write', 'documents:send']);

        foreach ([['stranger@example.com'], ['gone@example.com'], ['accounts@example.com', 'evil@example.com']] as $to) {
            forgetApiAuth();
            $this->withToken($token)->postJson("/api/documents/{$document->id}/send", ['to' => $to])
                ->assertStatus(422)->assertJsonPath('reason', 'recipient_not_allowed')
                ->assertJsonPath('violations.0.code', 'recipient_not_allowed');
        }
        forgetApiAuth();
        $this->withToken($token)->postJson("/api/documents/{$document->id}/send", ['to' => ['accounts@example.com', 'billing-replies@example.com']])->assertStatus(202);
        expect($foreign->customer_id)->not->toBe($document->customer_id);

        forgetApiAuth();
        $this->actingAs(User::factory()->create(), 'web')->postJson("/api/documents/{$document->id}/send", ['to' => ['stranger@example.com']])
            ->assertStatus(202)->assertJsonPath('actor_type', 'user');
    });

    it('lists, filters and shows the log and serves the .eml', function () {
        $document = sentInvoice();
        $mail = runMailJob(app(SendDocument::class)->handle(systemActor(), $document, []));
        $other = testMailRow();
        $this->withToken(apiToken(['api:read']));

        $this->getJson('/api/mails', ['Accept' => 'application/json'])->assertOk()->assertJsonCount(2);
        $this->getJson('/api/mails?status=sent', ['Accept' => 'application/json'])->assertJsonPath('0.id', $mail->id)->assertJsonCount(1);
        $this->getJson("/api/mails?customer_id={$document->customer_id}", ['Accept' => 'application/json'])->assertJsonCount(1);
        $this->getJson('/api/mails?kind=test', ['Accept' => 'application/json'])->assertJsonPath('0.id', $other->id);
        $this->getJson('/api/mails?q=ida@', ['Accept' => 'application/json'])->assertJsonCount(1);
        $this->getJson('/api/mails?date_from=2000-01-01&date_to=2000-12-31', ['Accept' => 'application/json'])->assertJsonCount(0);
        $this->getJson('/api/mails?status=nope', ['Accept' => 'application/json'])->assertStatus(422);
        $this->getJson("/api/mails/{$mail->id}", ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('message_id', $mail->message_id)
            ->assertJsonPath('eml_url', "/api/mails/{$mail->id}/eml")
            ->assertJsonPath('document.number', $document->number);
        $eml = $this->get("/api/mails/{$mail->id}/eml")->assertOk()->assertHeader('Content-Type', 'message/rfc822');
        expect(hash('sha256', $eml->getContent()))->toBe($mail->eml_sha256);
        $this->get("/api/mails/{$other->id}/eml")->assertStatus(409)->assertJsonPath('reason', 'no_eml');

        $this->getJson("/api/documents/{$document->id}", ['Accept' => 'application/json'])
            ->assertJsonPath('last_sent_at', $mail->sent_at->toAtomString())
            ->assertJsonPath('mails.0.id', $mail->id);
        $this->getJson('/api/documents', ['Accept' => 'application/json'])->assertJsonPath('0.last_sent_at', $mail->sent_at->toAtomString());
    });

    it('retries a failed mail with the same rights and answers 409 for others', function () {
        $document = sentInvoice();
        $mail = app(SendDocument::class)->handle(systemActor(), $document, []);
        app(DeliverMail::class)->fail($mail);
        $token = apiToken(['api:write', 'documents:send']);

        $this->withToken($token)->postJson("/api/mails/{$mail->id}/retry")->assertStatus(202)->assertJsonPath('retry_of_id', $mail->id);
        forgetApiAuth();
        $this->withToken($token)->postJson('/api/mails/'.testMailRow(['status' => MailStatus::Sent])->id.'/retry')->assertStatus(409)->assertJsonPath('reason', 'mail_not_failed');
    });

    it('sends a test mail synchronously to the reply-to address and logs it, a failure too', function () {
        $user = User::factory()->create();
        config(['mail.default' => 'array']);
        // the array mailer counts as not configured: check the route with a configured smtp mailer that fails …
        mailConfigured();
        brokenMailer();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'broken']);
        Mail::forgetMailers();

        $this->actingAs($user, 'web')->postJson('/api/organization/test-mail')
            ->assertStatus(503)->assertJsonPath('reason', 'mail_send_failed');
        $failed = SentMail::query()->sole();
        expect($failed->kind->value)->toBe('test')->and($failed->status)->toBe(MailStatus::Failed)->and($failed->to)->toBe(['billing-replies@example.com']);

        // … and with a working transport
        config(['mail.mailers.smtp.transport' => 'array']);
        Mail::forgetMailers();
        $this->actingAs($user, 'web')->postJson('/api/organization/test-mail')
            ->assertStatus(201)->assertJsonPath('status', 'sent')->assertJsonPath('kind', 'test');
        forgetApiAuth();
        $this->withToken(apiToken(['api:write', 'documents:send']))->postJson('/api/organization/test-mail')->assertForbidden();
    });

    it('says can_send in the preview once mail is configured', function () {
        $document = sentInvoice();

        $this->withToken(apiToken(['api:read']))->getJson("/api/documents/{$document->id}/mail-preview")
            ->assertJsonPath('can_send', true)->assertJsonPath('reason', null)->assertJsonPath('to', ['ida@example.com']);
    });
});

describe('MCP', function () {
    it('sends with documents:send only, and only to master data addresses', function () {
        $document = sentInvoice();

        $without = mcpCall(apiToken(['mcp']), 'send-document', ['id' => $document->id]);
        expect($without['error'])->toBeTrue()->and($without['text'])->toContain('missing_ability');

        $token = apiToken(['mcp', 'documents:send']);
        $stranger = mcpCall($token, 'send-document', ['id' => $document->id, 'to' => ['stranger@example.com']]);
        expect($stranger['error'])->toBeTrue()->and($stranger['text'])->toContain('recipient_not_allowed')->and($stranger['text'])->toContain('to.0');

        $sent = mcpCall($token, 'send-document', ['id' => $document->id, 'bcc_self' => true]);
        expect($sent['error'])->toBeFalse()
            ->and($sent['data'])->toMatchArray(['status' => 'queued', 'to' => ['ida@example.com'], 'bcc' => ['billing-replies@example.com'], 'actor_type' => 'token']);
    });

    it('lists mails with attempts, errors, Message-ID and server answer, and shows them in get-document', function () {
        $document = sentInvoice();
        $mail = app(SendDocument::class)->handle(systemActor(), $document, []);
        brokenMailer();
        app(DeliverMail::class)->handle(systemActor(), $mail, final: true);

        $list = mcpJson(mcpTool(ListMailsTool::class, ['status' => 'failed']));
        $item = mcpJson(mcpTool(GetDocumentTool::class, ['id' => $document->id]));

        expect($list['total'])->toBe(1)
            ->and($list['items'][0])->toHaveKeys(['attempts', 'error', 'message_id', 'server_response'])
            ->and($list['items'][0]['attempts'])->toHaveCount(1)
            ->and($item['last_sent_at'])->toBeNull()
            ->and($item['mails'][0])->toMatchArray(['id' => $mail->id, 'status' => 'failed']);
    });
});

it('keeps the actor of the row for the events the job writes', function () {
    $user = User::factory()->create();
    $document = sentInvoice();
    $mail = app(SendDocument::class)->handle(Actor::user($user), $document, []);

    runMailJob($mail);

    expect($document->events()->where('action', EventAction::Sent)->sole()->user_id)->toBe($user->id)
        ->and(DocumentFile::query()->count())->toBeGreaterThan(0);
});

it('lists failed and stuck document mails on the overview until the document was sent', function () {
    $failedDoc = sentInvoice();
    $failed = app(SendDocument::class)->handle(systemActor(), $failedDoc, []);
    app(DeliverMail::class)->fail($failed);
    $stuckDoc = sentInvoice();
    $this->travel(-20)->minutes();
    $stuck = app(SendDocument::class)->handle(systemActor(), $stuckDoc, []);
    $this->travelBack();
    app(SendDocument::class)->handle(systemActor(), sentInvoice(), []);
    testMailRow();

    $reasons = fn (): array => collect(Overview::build(now()->toImmutable())['attention'])
        ->whereIn('reason', ['mail_failed', 'mail_stuck'])->mapWithKeys(fn (array $row): array => [$row['mail_id'] => [$row['reason'], $row['id']]])->all();

    expect($reasons())->toEqual([$failed->id => ['mail_failed', $failedDoc->id], $stuck->id => ['mail_stuck', $stuckDoc->id]]);

    runMailJob(app(RetryMail::class)->handle(systemActor(), $failed->fresh()));
    mailConfigured();
    expect($reasons())->toEqual([$stuck->id => ['mail_stuck', $stuckDoc->id]]);
});
