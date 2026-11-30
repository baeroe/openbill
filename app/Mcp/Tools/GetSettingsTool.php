<?php

namespace App\Mcp\Tools;

use App\ApiResource\OrganizationResource;
use App\Enums\DocumentType;
use App\Mcp\Output;
use App\Models\Organization;
use App\State\Provider\CustomerNumberingProvider;
use App\State\Provider\DocumentTypeProvider;
use App\Support\Actor;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-settings')]
#[Title('Settings')]
#[Description('The organization (the sender: address, VAT ID, register number, bank, taxation mode, custom fields, reply-to address of mails, whether mail is configured) and the document types (compliance profile basic or en16931, default template and texts, default mail subject and text block, payment term, validity, numbering with the next number) and the customer numbering (pattern and next number of new customers created without a number).')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetSettingsTool extends OpenbillTool
{
    protected function run(Request $request, Actor $actor): Response
    {
        return Output::json([
            'organization' => Output::resource(OrganizationResource::fromModel(Organization::current())),
            'document_types' => array_map(
                fn (DocumentType $type): array => Output::resource(DocumentTypeProvider::resource($type)),
                DocumentType::cases(),
            ),
            'customer_numbering' => Output::resource(CustomerNumberingProvider::resource()),
        ]);
    }
}
