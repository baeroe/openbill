<?php

use App\Enums\ActorType;
use App\Enums\ComplianceProfile;
use App\Enums\DiscountType;
use App\Enums\DocumentFileKind;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\EventAction;
use App\Enums\FieldScope;
use App\Enums\FieldType;
use App\Enums\MailKind;
use App\Enums\MailStatus;
use App\Enums\PositionKind;
use App\Enums\RecurringTiming;
use App\Enums\RenderPart;
use App\Enums\RenderScenario;
use App\Enums\SupplyType;
use App\Enums\TaxationMode;
use App\Enums\TaxCategory;
use App\Enums\TaxTreatment;
use App\Enums\TextBlockKind;
use App\Enums\TokenAbility;

it('uses the exact values from the spec', function (string $enum, array $values) {
    expect(array_map(fn (BackedEnum $case): string|int => $case->value, $enum::cases()))->toBe($values);
})->with([
    'document types' => [DocumentType::class, ['offer', 'confirmation', 'invoice', 'cancellation', 'text']],
    'statuses' => [DocumentStatus::class, ['draft', 'open', 'accepted', 'rejected', 'done', 'paid', 'cancelled', 'closed']],
    'position kinds' => [PositionKind::class, ['item', 'text', 'optional']],
    'discount types' => [DiscountType::class, ['percent', 'amount']],
    'field scopes' => [FieldScope::class, ['org', 'customer', 'contact', 'document', 'position']],
    'field types' => [FieldType::class, ['text', 'textarea', 'number', 'money', 'date', 'select', 'boolean', 'image']],
    'tax categories' => [TaxCategory::class, ['S', 'Z', 'E', 'AE', 'K', 'G', 'O']],
    'supply types' => [SupplyType::class, ['goods', 'services']],
    'taxation modes' => [TaxationMode::class, ['regular', 'small_business']],
    'tax treatments' => [TaxTreatment::class, ['domestic', 'eu_reverse_charge', 'third_country']],
    'profiles' => [ComplianceProfile::class, ['basic', 'en16931']],
    'token abilities' => [TokenAbility::class, ['api:read', 'api:write', 'mcp', 'templates:render', 'templates:write', 'documents:send']],
    'text block kinds' => [TextBlockKind::class, ['intro', 'closing', 'payment', 'note', 'clause', 'mail']],
    'mail kinds' => [MailKind::class, ['document', 'test']],
    'mail status' => [MailStatus::class, ['queued', 'sent', 'failed']],
    'actor types' => [ActorType::class, ['user', 'token', 'system']],
    'event actions' => [EventAction::class, ['created', 'updated', 'finalized', 'status_changed', 'converted', 'converted_from', 'cancelled', 'duplicated', 'generated', 'deleted', 'sent', 'send_failed']],
    'recurring timings' => [RecurringTiming::class, ['advance', 'arrears']],
    'file kinds' => [DocumentFileKind::class, ['pdf', 'xml']],
    'render parts' => [RenderPart::class, ['header', 'body', 'footer', 'css', 'manifest', 'intro', 'closing']],
    'render scenarios' => [RenderScenario::class, ['short_invoice', 'long_invoice', 'small_business', 'reverse_charge', 'offer_with_options', 'text_document']],
]);
