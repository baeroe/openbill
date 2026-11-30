<?php

use App\Actions\FinalizeDocument;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MailStatus;
use App\Enums\RecurringTiming;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\DocumentSnapshot;
use App\Models\FieldDefinition;
use App\Models\Organization;
use App\Models\RecurringDocument;
use App\Models\SentMail;
use App\Models\Template;
use App\Models\User;
use App\Support\Overview;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;

it('seeds the demo data from the clickdummy', function () {
    $this->seed(DemoSeeder::class);

    expect(Organization::current()->name)->toBe('Studio Nordlicht')
        ->and(Customer::query()->orderBy('number')->pluck('name')->all())
        ->toBe(['Hafenkontor Lindqvist GmbH', 'Fjord Analytics AB', 'Hotel Alpenglück', 'Kulturwerk Elbinsel e. V.'])
        ->and(Contact::query()->count())->toBe(5)
        ->and(FieldDefinition::query()->count())->toBe(8)
        ->and(Template::query()->orderBy('slug')->pluck('slug')->all())->toBe(['kante', 'klar', 'leise'])
        ->and(Document::query()->count())->toBe(10)
        ->and(Document::query()->whereNotNull('finalized_at')->count())->toBe(6)
        ->and(DocumentSnapshot::query()->count())->toBe(6)
        ->and(Document::query()->where('status', DocumentStatus::Draft)->count())->toBe(4);
});

it('seeds a monthly plan "Monitoring" with two generated drafts', function () {
    $this->seed(DemoSeeder::class);

    $plan = RecurringDocument::query()->sole();
    $template = $plan->template()->with('groups.positions')->firstOrFail();
    $generated = Document::query()->where('recurring_document_id', $plan->id)->orderBy('recurring_period_start')->get();
    $lastMonth = CarbonImmutable::today()->startOfMonth()->subMonth();

    expect($plan->name)->toBe('Monitoring')
        ->and($plan->interval_months)->toBe(1)
        ->and($plan->timing)->toBe(RecurringTiming::Arrears)
        ->and($plan->next_run_on->toDateString())->toBe(CarbonImmutable::today()->startOfMonth()->addMonth()->toDateString())
        ->and($template->is_template)->toBeTrue()
        ->and($template->type)->toBe(DocumentType::Invoice)
        ->and($template->customer?->name)->toBe('Hafenkontor Lindqvist GmbH')
        ->and($template->groups->first()?->positions->first()?->title)->toBe('Monitoring {month} {year}')
        ->and($generated)->toHaveCount(2)
        ->and($generated->every(fn (Document $d): bool => $d->status === DocumentStatus::Draft))->toBeTrue()
        ->and($generated->last()?->service_date?->toDateString())->toBe($lastMonth->toDateString())
        ->and($generated->last()?->load('groups.positions')->groups->first()?->positions->first()?->title)
        ->toBe('Monitoring '.$lastMonth->locale('de')->translatedFormat('F Y'));
});

it('seeds a failed mail of a paid invoice: the log and the overview show it', function () {
    $this->seed(DemoSeeder::class);

    $mail = SentMail::query()->sole();

    expect($mail->status)->toBe(MailStatus::Failed)
        ->and($mail->document?->number)->toEndWith('-0041')
        ->and($mail->to)->toBe(['max@alpenglueck.example'])
        ->and($mail->attempts)->toHaveCount(3)
        ->and(array_column($mail->attachments, 'kind'))->toBe(['pdf', 'xml'])
        ->and(array_column($mail->attachments, 'sha256'))->toBe(DocumentFile::query()->where('document_id', $mail->document_id)->orderBy('kind')->pluck('sha256')->all())
        ->and(collect(Overview::build(CarbonImmutable::today())['attention'])->firstWhere('reason', 'mail_failed')['mail_id'] ?? null)->toBe($mail->id);
});

it('stores totals computed by the domain', function () {
    $this->seed(DemoSeeder::class);
    $year = now()->format('Y');

    $paid = Document::query()->where('number', "RE-{$year}-0041")->firstOrFail();
    $reverseCharge = Document::query()->where('number', "RE-{$year}-0040")->firstOrFail();
    $offer = Document::query()->where('number', "AN-{$year}-0001")->firstOrFail();

    // 24 h × 95 + 49 hosting = 2329.00 net, 19 % VAT
    expect($paid->status)->toBe(DocumentStatus::Paid)
        ->and($paid->paid_at)->not->toBeNull()
        ->and($paid->net_total)->toBe('2329.00')
        ->and($paid->gross_total)->toBe('2771.51')
        // EU reverse charge: no VAT
        ->and($reverseCharge->gross_total)->toBe('1320.00')
        // 890 + 3 × 760 + 52 × 95 = 8110.00; the optional maintenance does not count
        ->and($offer->net_total)->toBe('8110.00')
        ->and($offer->snapshot?->data['org']['name'])->toBe('Studio Nordlicht');
});

it('keeps users and can run twice; the number ranges continue', function () {
    $user = User::factory()->create();

    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    $draftOffer = Document::query()->where('type', DocumentType::Offer)->where('status', DocumentStatus::Draft)->firstOrFail();
    $draftInvoice = Document::query()->where('type', DocumentType::Invoice)->where('status', DocumentStatus::Draft)->whereNull('recurring_document_id')->firstOrFail();
    $year = now()->format('Y');

    expect(User::query()->whereKey($user->id)->exists())->toBeTrue()
        ->and(Document::query()->count())->toBe(10)
        ->and(RecurringDocument::query()->count())->toBe(1)
        ->and(app(FinalizeDocument::class)->handle(systemActor(), $draftOffer)->number)->toBe("AN-{$year}-0004")
        ->and($draftInvoice->source_id)->not->toBeNull();
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class)
        ->and(Organization::current()->name)->not->toBe('Studio Nordlicht');
});

it('archives a PDF for every finalized demo document and the XML for e-invoices', function () {
    $this->seed(DemoSeeder::class);

    $finalized = Document::query()->whereNotNull('finalized_at');
    expect(DocumentFile::query()->where('kind', 'pdf')->count())->toBe((clone $finalized)->count())
        ->and(DocumentFile::query()->where('kind', 'xml')->count())->toBe((clone $finalized)->whereIn('type', ['invoice', 'cancellation'])->count());
    foreach (DocumentFile::all() as $file) {
        Storage::disk('archive')->assertExists($file->path);
    }
});

it('removes the archive files of the previous demo data', function () {
    $this->seed(DemoSeeder::class);
    $old = Storage::disk('archive')->allFiles();
    $this->seed(DemoSeeder::class);

    expect(array_intersect($old, Storage::disk('archive')->allFiles()))->toBe([])
        ->and(count(Storage::disk('archive')->allFiles()))->toBe(DocumentFile::query()->count());
});

it('lets the demo invoice draft be finalized as e-invoice', function () {
    $this->seed(DemoSeeder::class);
    $draft = Document::query()->where('type', DocumentType::Invoice)->where('status', DocumentStatus::Draft)->whereNull('recurring_document_id')->firstOrFail();

    $done = app(FinalizeDocument::class)->handle(systemActor(), $draft);

    expect($done->status)->toBe(DocumentStatus::Open)
        ->and($done->files->map(fn (DocumentFile $file): string => $file->kind->value)->sort()->values()->all())->toBe(['pdf', 'xml']);
});
