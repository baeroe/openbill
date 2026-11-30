# REST API

openbill has a REST API under `/api`. The UI, AI agents and the template toolkit use the same endpoints, and every change runs through the same rules: a finalized document can no longer be changed, custom fields are validated, and every step is logged.

The interactive reference (Swagger UI) is at `/api/docs`, the OpenAPI document at `/api/docs.jsonopenapi`. Both work without a token.

## Authentication

Send a token in the `Authorization` header:

```bash
export OPENBILL_URL=https://openbill.ddev.site   # your instance
export OPENBILL_TOKEN='01J…|openbill_…'

curl -H "Authorization: Bearer $OPENBILL_TOKEN" -H 'Accept: application/json' "$OPENBILL_URL/api/documents"
```

Create a token under **Settings → API & MCP** in the app (see [MCP](/en/mcp#connect)) or on the command line. The token is shown once:

```bash
php artisan app:create-token admin@example.com --name=agent --ability=api:read --ability=api:write
# in DDEV: ddev artisan app:create-token …
```

| Ability | Allows |
|---|---|
| `api:read` | reading all resources, PDF/XML downloads, position suggestions, previews |
| `api:write` | everything `api:read` allows, plus creating, changing and deleting |
| `templates:render` | previews: `POST /api/render`, `GET /api/render/sources`, `GET /api/render/schema`. **This is read access to all documents:** the token can render every document (customer, address, positions, amounts) and `render/sources` lists recent documents with number and customer name. The toolkit needs this to preview templates with real documents. |
| `templates:write` | reading and writing **one** template (`--template=<id>`): `GET /api/templates/{id}`, `GET /api/templates/{id}/package`, `PUT /api/templates/{id}/files`. The [template toolkit](/en/template-toolkit) download creates such a token together with `templates:render`; such a bound token renders (`POST /api/render`) only with its own template, named as `template_id` (missing or another → 403). |
| `mcp` | the [MCP server](/en/mcp) only (no REST endpoint) |
| `documents:send` | sending documents by email, together with `api:write` (REST) or `mcp` (MCP), and only to addresses from the customer's master data (see [Email](#email)); no other ability includes it |

Without a valid token the API answers `401`, with a token that lacks the ability `403`. A revoked or expired token gets `401`.

The openbill UI itself uses the API with its login session (no token needed in the browser).

## Formats

- `Accept: application/json` – plain JSON. Lists are arrays of the current page.
- `Accept: application/ld+json` (default) – JSON-LD. Lists are objects with `member`, `totalItems` and `view` (links to the first, last, next and previous page).
- Field names are snake_case. Amounts and quantities are strings (`"1130.50"`, `"10.0000"`); numbers with decimals in a request are refused. Dates are `YYYY-MM-DD`, IDs are ULIDs.
- Every field of a resource is always present; fields without a value are `null` (for example `"number": null` of a draft).
- Lists of customers and documents are paginated: `?page=2&itemsPerPage=50` (up to 100, default 30).
- `PATCH` changes only the keys you send. `groups` of a document and `contacts` of a customer always replace the whole list (send the `id` of a group, position or contact to keep it).
- Send `Accept-Language: de` for German messages.

## Errors

Every error is `application/problem+json`:

```json
{
  "type": "urn:openbill:problem:document_locked",
  "title": "Conflict",
  "status": 409,
  "detail": "INV-2026-0007 is finalized and can no longer be changed.",
  "reason": "document_locked",
  "document_id": "01J…",
  "number": "INV-2026-0007"
}
```

`reason` is stable and meant for programs:

| Status | `reason` | Extra fields |
|---|---|---|
| 400 | `bad_request` (body is not a JSON object) | |
| 401 | `unauthenticated` | |
| 403 | `forbidden` | |
| 404 | `not_found` | |
| 409 | `document_locked` | `document_id`, `number` |
| 409 | `status_transition`, `conversion`, `duplicate_cancellation`, `cancellation_needs_invoice`, `cancellation_source`, `cancellation_customer`, `no_e_invoice`, `customer_has_finalized_documents`, `template_built_in`, `template_in_use` | |
| 422 | `validation_failed` | `violations: [{path, message}]` |
| 422 | `compliance_failed` (finalizing) | `violations: [{path, message, code}]` |
| 422 | `template_render_failed` (finalizing) | `errors: [{part, file, line, message}]` |
| 422 | `einvoice_invalid` | `errors: [message]` |
| 429 | `too_many_requests` | |
| 503 | `pdf_render_failed` (PDF service unavailable, try again) | |

Paths come in two forms. **Validation** uses the position in the request: `groups.0.positions.1.custom.ticket` is the custom field `ticket` of the second position in the first group. **Compliance** (`issues` of a draft, `compliance_failed`) uses IDs, because it describes the saved document: `positions.01J….unit`, `document.custom.project_name`, `customer.address`.

## Resources

| Resource | Endpoints |
|---|---|
| Customers | `GET/POST /api/customers` (`?q=`), `GET/PATCH/DELETE /api/customers/{id}` |
| Documents | `GET/POST /api/documents` (`?type= &status= &customer_id= &q= &date_from= &date_to= &sort=`), `GET/PATCH/DELETE /api/documents/{id}` |
| Document actions | `POST /api/documents/{id}/finalize`, `…/status` (`{"status": "accepted"}`), `…/convert` (`{"type": "invoice"}`), `…/cancel`, `…/duplicate` |
| Downloads | `GET /api/documents/{id}/pdf` (`?inline=1`), `GET /api/documents/{id}/xml` |
| Mail preview | `GET /api/documents/{id}/mail-preview` (see [Previews](#previews)) |
| Email | `POST /api/documents/{id}/send`, `GET /api/mails` (`?status= &kind= &document_id= &customer_id= &date_from= &date_to= &q=`), `GET /api/mails/{id}`, `GET /api/mails/{id}/eml`, `POST /api/mails/{id}/retry` (see [below](#email)) |
| Recurring documents | `GET/POST /api/recurring-documents` (`?customer_id= &type=`), `GET/PATCH/DELETE /api/recurring-documents/{id}`, `POST …/{id}/pause`, `…/resume`, `…/generate` (see [below](#recurring-documents)) |
| Position suggestions | `GET /api/position-suggestions` (`?q= &limit=`) |
| Custom fields | `GET/POST /api/field-definitions` (`?scope= &doc_type=`), `GET/PATCH/DELETE /api/field-definitions/{id}` |
| Tax rates, units | `GET/POST /api/tax-rates`, `/api/units` (`?include_archived=1`), `GET/PATCH/DELETE …/{id}` – `DELETE` archives |
| Text blocks | `GET/POST /api/text-blocks` (`?kind=`), `GET/PATCH/DELETE /api/text-blocks/{id}` |
| Document types | `GET /api/document-types`, `GET/PATCH /api/document-types/{type}` (profile, template, texts, terms, number range) |
| Organization | `GET/PATCH /api/organization` |
| Customer numbering | `GET/PATCH /api/customer-numbering` (`pattern`, `reset_yearly`, `next_value`; `next_number` read-only) |
| Templates | `GET /api/templates`, `POST /api/templates` (package ZIP as multipart field `package`), `GET/DELETE /api/templates/{id}`, `PUT /api/templates/{id}/files`, `GET /api/templates/{id}/package` |
| Preview | `POST /api/render`, `GET /api/render/sources`, `GET /api/render/schema` |

Additional endpoints:

| Endpoint | What it does |
|---|---|
| `POST /api/templates/{id}/duplicate` | editable copy of a template (also of a built-in one), 201 |
| `POST /api/field-definitions/reorder` | order of all fields of one level: `{"scope", "ids"}` |
| `POST /api/uploads`, `GET /api/uploads/{name}` | image for an image field (multipart `file`, at most 1 MB); the answer's `path` is the field value |
| `GET`, `POST`, `DELETE /api/organization/logo` | logo of the organization (multipart `logo`) |
| `GET /api/document-types/{type}/number-preview?pattern=…&reset_yearly=1&next_value=…` | next number for a pattern that is not saved yet |
| `GET /api/customer-numbering/preview?pattern=…&reset_yearly=1&next_value=…` | the same for customer numbers |
| `POST /api/tax-rates/{id}/restore`, `POST /api/units/{id}/restore` | undo of the archiving `DELETE` |

Customers have `supply_type` (`goods` or `services`, default `services`) and `customer_kind` (`business` or `consumer`, default `business`); for customers outside the EU they decide between tax category `G`, `O` (services to businesses) and the regular rate (services to consumers) (see [e-invoices](/en/e-invoice#taxes)). User management (`/api/users`, `/api/users/{id}/disable|enable`, `/api/invitations`) and changing the own password (`PUT /api/account/password`) are only open to the session of the app, never to tokens; disabled accounts get no API tokens and their existing ones stop working.

A document in a list has the short form (number, status, customer, totals, dates). Finalized invoices also have `open_amount`: the gross total minus finalized (partial) cancellations, i.e. what is still owed while the invoice is open (`null` for other documents and drafts). A cancellation must credit more than 0 and at most that amount; otherwise finalizing answers `compliance_failed` with the code `cancellation_not_credit` or `cancellation_exceeds_invoice` at the path `positions`. `GET /api/documents/{id}` adds texts, custom fields, `groups` with their positions, `totals` (net, tax, gross, tax breakdown, legal notes, per position the line amount before and after the discount) and – for drafts – `issues`: everything finalizing would still complain about.

Text documents (`type: text`, `GET /api/documents?type=text`) are created with `POST /api/documents` and take `title`, `body` (Markdown, at most 100,000 characters), `slug` (`a-z`, `0-9`, hyphens, at most 64 characters) and `is_public` instead of `groups`; the customer is optional. The fields belong to text documents only (`422` on other types), `is_public` needs a `slug` (`422`), groups with positions or headings are `422`. Format errors are `422`; a public text with a customer is the issue `public_with_customer` at `document.is_public` and blocks finalizing, like an empty `title` or `body` (`document.title`, `document.body`). The document of a finalized public text without customer has `public_url` (this version: `/legal/<slug>/<number>`) and `public_latest_url` (newest version: `/legal/<slug>`), otherwise both are `null`; the routes need no token (see [text documents](/en/text-documents#public-link)). Quotes and order confirmations take `attachments`, a list of at most 10 short names (each once, `a-z`, `0-9`, hyphens; `422` on other types); `GET /api/text-documents/slugs` lists what can be named (newest finalized version of every short name, never a text with a customer). A short name without such a text is the issue `attachment_missing` at `document.attachments.<index>` and blocks finalizing. In the document, `attachments` holds the short names of a draft and the frozen versions `{slug, document_id, number, title, is_public, sha256}` of a finalized one; the document types (`GET|PATCH /api/document-types/{type}`) have `attachments` as the default of new quotes and confirmations. Finalizing numbers them `T-…` and sets the status `closed`; they can be duplicated, drafts deleted, but never converted or cancelled (`409` `conversion`).

The `status` filter of `GET /api/documents` also takes `overdue`: open invoices whose due date has passed. Overdue is not a status of its own, so documents never carry it.

## The main flow with curl

```bash
H=(-H "Authorization: Bearer $OPENBILL_TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json')

# a customer
CUSTOMER=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/customers" -d '{
  "name": "Hafenkontor Lindqvist GmbH", "street": "Kaistraße 4", "zip": "20457", "city": "Hamburg", "country": "DE"
}' | jq -r .id)

UNIT=$(curl -s "${H[@]}" "$OPENBILL_URL/api/units" | jq -r '.[] | select(.code=="HUR") | .id')
VAT=$(curl -s "${H[@]}" "$OPENBILL_URL/api/tax-rates" | jq -r '.[] | select(.percent=="19.00") | .id')

# an offer with a group
OFFER=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents" -d "{
  \"type\": \"offer\", \"customer_id\": \"$CUSTOMER\",
  \"groups\": [{\"title\": \"Workshop\", \"positions\": [
    {\"kind\": \"item\", \"title\": \"Discovery workshop\", \"quantity\": \"8\", \"unit_price\": \"120\", \"unit_id\": \"$UNIT\", \"tax_rate_id\": \"$VAT\"}
  ]}]
}" | jq -r .id)

# finalize, accept, convert into an invoice
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$OFFER/finalize" | jq -r .number
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$OFFER/status" -d '{"status": "accepted"}' > /dev/null
INVOICE=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$OFFER/convert" -d '{"type": "invoice"}' | jq -r .id)

# what is still missing? (empty list = ready)
curl -s "${H[@]}" "$OPENBILL_URL/api/documents/$INVOICE" | jq .issues

# finalize the invoice, download the PDF, mark it paid
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$INVOICE/finalize" | jq -r .number
curl -s -H "Authorization: Bearer $OPENBILL_TOKEN" -o invoice.pdf "$OPENBILL_URL/api/documents/$INVOICE/pdf"
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$INVOICE/status" -d '{"status": "paid"}' > /dev/null

# cancel it: creates the cancellation draft (all positions negated; reduce them for a partial cancellation),
# finalizing it cancels the invoice once nothing is left of it
CANCELLATION=$(curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$INVOICE/cancel" | jq -r .id)
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$CANCELLATION/finalize" | jq -r .status
```

## Saving drafts

`PATCH /api/documents/{id}` saves a draft and answers with the new totals and open issues – the editor's autosave uses exactly this. The body takes `date`, `customer_id`, `contact_id`, `service_date`, `service_date_end`, `due_date`, `valid_until`, `intro`, `closing`, `template_id`, `locale`, `custom` and `groups`:

```json
{
  "groups": [
    {"id": "01J…", "title": "Workshop", "positions": [
      {"id": "01J…", "kind": "item", "title": "Discovery workshop", "description": "", "quantity": "8",
       "unit_price": "120", "discount_type": "percent", "discount_value": "10",
       "unit_id": "01J…", "tax_rate_id": "01J…", "custom": {"ticket": "OPS-12"}}
    ]},
    {"title": null, "positions": [{"kind": "text", "title": "Travel costs are billed separately."}]}
  ]
}
```

A group with `"title": null` holds loose positions (no heading, no subtotal). `kind` is `item`, `text` or `optional` (offers only). A finalized document answers `409 document_locked`.

A position's discount is `discount_type` (`percent` or `amount`; `null` or left out: none) with `discount_value` as a string with at most two decimals: `"10"` takes 10 % off the line amount, `"100"` makes the line free, `{"discount_type": "amount", "discount_value": "50.00"}` takes 50 euros off. A percentage above 100, a negative value or a type without a value is answered with `422` at `groups.<g>.positions.<p>.discount_value`; a fixed amount larger than the line amount is an issue (`discount_exceeds_line` at `positions.<id>.discount`) that blocks finalizing. Text lines never keep a discount. In `totals.lines` every position has `before_discount` (quantity × unit price), `discount` and `net` (= `before_discount` − `discount`); the discount has the sign of the line, so it is negative in a cancellation.

## Recurring documents

A recurring document is a plan that generates ordinary drafts from its template on fixed dates. `POST /api/recurring-documents` creates a plan either with a new template (`type`: `offer`, `confirmation`, `invoice` or `text`; `customer_id` optional) or as a copy of any document but a cancellation (`from_document_id`, also another template), plus the plan fields:

```json
{"name": "Monitoring", "type": "invoice", "customer_id": "01J…",
 "interval_months": 1, "timing": "advance", "start_on": "2026-12-01", "end_on": null}
```

`interval_months` is 1–24, `timing` is `advance` (the period starts at the run) or `arrears` (the period ends the day before the run), `end_on` is the last possible run (inclusive). The answer (also of `GET`) adds `template_document_id`, `type` and `customer` (`{id, number, name}`) of the template, `next_run_on` (`null`: ended), `paused`, `last_run_at`, `last_error`, `generated_count` and `next_runs`: the next three runs with their periods (`{run_on, period_start, period_end}`).

The template is a hidden document: it never shows up in `GET /api/documents` and cannot be finalized. Its content (customer, texts, positions, placeholders `{month}`, `{year}`, `{period}`) is read and changed with `GET|PATCH /api/documents/{template_document_id}`; `DELETE` there answers `409 template_delete_via_plan`.

- `PATCH /api/recurring-documents/{id}` changes `name` and `end_on` at any time; `start_on`, `interval_months` and `timing` only until the first draft was generated, after that `409 recurring_schedule_locked`.
- `POST …/{id}/pause` and `…/resume`: a resumed plan continues with the first run from today, paused periods are not caught up.
- `POST …/{id}/generate` generates the draft of `next_run_on` right away (also a future one), moves the plan to its next run and answers `201` with the new document. A paused or ended plan answers `409 recurring_inactive`.
- `DELETE /api/recurring-documents/{id}` deletes the plan and its template; generated documents stay. The plan then answers `404`.

## Previews

`POST /api/render` renders a saved document, unsaved draft changes (`draft`, same body as `PATCH`) or sample data (`scenario`), optionally with unsaved template parts (`template`). The answer has `header`, `body`, `footer` (complete HTML documents), `paper`, `totals`, `issues` and `errors`. Template problems are not an HTTP error: they come back in `errors` with part, file and line, and the request still answers `200`.

```bash
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/render" -d '{"scenario": "long_invoice", "locale": "en"}' | jq .errors
```

`GET /api/documents/{id}/mail-preview` renders the [mail text](/en/documents#mail-text) of a document as it is saved (nothing is stored or sent; read rights are enough). The answer: `subject` and `body` as plain text, `errors` (`[{path, line, message}]`, path `mail_subject` or `mail_body`; the part with the error is empty), `to` (suggested recipients: the current email of the document's contact, else of the customer, else the one in the snapshot), `reply_to`, `attachments` (`[{filename, kind}]`, `kind` `pdf`, `xml` or `attachment`), `can_send` and `reason`. Drafts only get subject and text (`reason` `document_not_finalized`); for finalized documents `can_send` is `true` and `reason` `null`, or `reason` is `mail_not_configured`, `mail_reply_to_missing` or `mail_render_failed`. Text documents answer `409` `document_type_not_sendable`. Documents take `mail_subject` (at most 255 characters) and `mail_body` (at most 20,000) like the other draft fields (`422` on text documents), document types `mail_subject` and `default_mail_block_id` (a text block with `kind` `mail`), the organization `mail_reply_to`.

`GET /api/render/sources` lists the sample scenarios and recent documents, `GET /api/render/schema` the fields a template can use per level (`?document_type=invoice` filters custom fields).

## Email

`POST /api/documents/{id}/send` mails a finalized quote, order confirmation, invoice or cancellation (see [Email](/en/email)). Tokens need `api:write` **and** `documents:send`; the session of the app may always send. All fields are optional:

```bash
curl -s "${H[@]}" -X POST "$OPENBILL_URL/api/documents/$ID/send" -d '{"to": ["ida@example.com"], "bcc_self": true}'
```

- `to`: 1 to 10 addresses. Default: the current email of the document's contact, else of the customer, else the one in the snapshot (`422` at `to` when there is none). **Tokens** may only name the email of the document's customer, of one of its contacts (not deleted) or the reply-to address; anything else is `422` `recipient_not_allowed` with the path `to.<index>`.
- `subject`, `body`: subject and text for this mail only (Liquid, same limits as `mail_subject`/`mail_body`); the document keeps its own.
- `bcc_self`: blind copy to the reply-to address.

The answer is `202` with the new row of the mail log, status `queued`; the queue worker sends it. Refusals: `409` `document_not_finalized`, `document_type_not_sendable`, `mail_not_configured`, `mail_reply_to_missing`; `422` `mail_render_failed` with `errors`.

A mail (`GET /api/mails/{id}`) has `kind` (`document`, `test`), `status` (`queued`, `sent`, `failed`), `document` (short form), `from`, `from_name`, `to`, `bcc`, `reply_to`, `subject`, `body`, `attachments` (`filename`, `kind` `pdf`/`xml`/`attachment`, `document_id`, `sha256`), `attempts` (`at`, `error` per failed try), `error`, `message_id`, `server_response`, `eml_sha256`, `eml_url`, `retry_of_id`, `actor_type`, `user_id`, `sent_at`. Reading the log needs `api:read`. `GET /api/mails/{id}/eml` downloads the mail as sent (`message/rfc822`, `409` `no_eml` when none is stored). `POST /api/mails/{id}/retry` sends a failed document mail again as a new row (`202`, same rights and recipient rule; `409` `mail_not_failed` otherwise). Documents have `last_sent_at`, and `GET /api/documents/{id}` lists their `mails` in short form. `POST /api/organization/test-mail` (session of the app only) sends a test mail to the reply-to address right away: `201` with the row, or `503` `mail_send_failed` with the error (the row stays in the log as `failed`).

## Templates

`PUT /api/templates/{id}/files` writes the given parts of an imported template – the toolkit's `push` does this:

```json
{
  "header": "…", "body": "…", "footer": "…", "css": "…",
  "manifest": {"name": "Fjord", "version": "1.1.0"},
  "assets": {"assets/logo.svg": "<base64>"}
}
```

`assets`, when sent, is the complete list. Built-in templates (Klar, Kante, Leise) are read-only: `409 template_built_in`. `GET /api/templates/{id}/package` downloads the template as package ZIP, `POST /api/templates` imports one (`-F package=@template.zip`).

## Downloads for other programs

The MCP server hands out signed download links for PDF and XML. They work without a token for 15 minutes; after that, or when changed, they answer `403`. A finalized document delivers its archived file. A draft is rendered live with a watermark. Its link is bound to the draft's content (fields, texts, customer and contact, template choice, groups and positions in their order): after any change of these it answers `403`, ask for a new link. Master data is read live, so a changed customer address or template shows up in a draft link. Once the draft is finalized, the link delivers the archived file.

## Limits

600 requests per minute per token (per IP without a token). Above that the API answers `429` with `Retry-After`.
