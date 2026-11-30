# Documents

openbill knows five document types. Each one moves through a small set of statuses; finalizing gives it a number and locks it.

| Type | Statuses |
|---|---|
| Offer | draft → open → accepted / rejected |
| Order confirmation | draft → open → done |
| Invoice | draft → open → paid; cancelled (set by a cancellation that covers the rest) |
| Cancellation | draft → closed |
| Text document | draft → closed |

"Overdue" is not a status: an open invoice whose due date has passed is shown as overdue.

## Drafts

A new draft takes the defaults of its document type: intro and closing text blocks, template, payment term (invoice: due date = date + payment term, service date = date), validity (offer: valid until = date + validity), the customer's default contact and the default values of custom fields. A draft can be changed freely. Positions are organized in groups with a title and a subtotal; positions without a group sit in a group without title.

Position kinds:

- **Item** – quantity × unit price, counts towards the total.
- **Text** – a line without amount.
- **Optional** – offers only; shown with its price but not part of the total.

Items and optional items can have a **discount**: a percentage of the line amount (0 to 100 %; 100 % makes the line free) or a fixed amount in euros (at most the line amount). The line total is quantity × unit price, rounded to cents, minus the discount; a percentage discount is rounded to cents too. A fixed amount larger than the line is reported by the check and blocks finalizing (the quantity or price may still change while you edit). Converting and duplicating keep the discount, and a cancellation mirrors it, so it credits exactly what the invoice line charged. A discount as a position of its own with a negative price still works as before.

Amounts and quantities are exact decimals. Through the API they are sent as strings with a dot (`"12.50"`); numbers like `12.5` or `"12,5"` are rejected with a message for that field. Quantities and unit prices have at most 11 digits before the dot (and 4 after it); line, group and document totals may be at most 9,999,999,999,999.99. Larger values are rejected with a message at the position (or the positions) instead of being saved.

## Mail text

Quotes, order confirmations, invoices and cancellations carry the **subject** and **text** of the mail that sends them (sending: see [Email](/en/email)). A new draft starts with the defaults of its document type: the subject field and the text block of the kind *Email* (see [Settings](/en/settings#document-types)). Duplicating copies the mail text, converting (e.g. quote → order confirmation) starts with the defaults of the new type, and [recurring documents](/en/recurring-documents#placeholders) replace `{month}`, `{year}` and `{period}` in it. Like everything else, the mail text is locked once the document is finalized.

When a document has no own subject or text, the default of its document type is used, and without one a built-in text in the document language: a greeting with the contact's name, the number, for invoices the amount and the due date, and the name of your organization.

Subject and text are plain text with the same Liquid placeholders as templates and text blocks. They are filled in when the mail is rendered, from the data of the document (finalized: from its snapshot). Nothing is escaped for HTML: `Müller & Söhne` stays `Müller & Söhne`. The subject becomes one line of at most 255 characters.

::: v-pre
```liquid
Invoice {{ document.number }} from {{ org.name }}
```

```liquid
{% if contact.full_name != blank %}Hello {{ contact.full_name }},{% else %}Hello,{% endif %}

please find attached our invoice {{ document.number }} for {{ document.gross_total | money }}.
Please pay by {{ document.due_date | date }}.

Kind regards
{{ org.name }}
```
:::

`GET /api/documents/{id}/mail-preview` shows the rendered mail and Liquid errors with field and line (see [REST API](/en/api#previews)); `POST /api/documents/{id}/send` sends a finalized document, a Liquid error then answers `422` with field and line. Text documents are never mailed and have no mail text.

## Text documents

A **text document** (type `text`) is for terms and conditions, service descriptions and small contracts: a title and a text in Markdown (at most 100,000 characters), the usual date and custom fields of the document level, and optionally a customer. It has no positions, no taxes and no totals, so it never counts in the overview, the sums of the document list, "open" or "overdue", and it cannot be converted or cancelled.

- **Short name and public:** a text document can carry a short name (`slug`: lowercase letters, digits and hyphens, e.g. `terms`) that all versions of a text share, and the flag **public**. A public text needs a short name and no customer; a public text with a customer is reported by the check (`public_with_customer`) and blocks finalizing.
- **Check:** date, title and text must not be empty and required custom fields of the document level must be filled. There are no customer, tax or organization rules.
- **Finalizing:** like a cancellation: number `T-{YYYY}-{0000}`, status `closed`, snapshot with title, text, short name and public flag, PDF in the archive. Afterwards all of this is locked. A new version is a copy: duplicate, change, finalize.

## Taxes and totals

Totals are computed per tax rate (net, tax, gross) and for the whole document; the tax of each rate is rounded once, commercially, to cents.

- **Small business (§ 19 UStG):** no VAT on any position (category E), the legal note is added automatically.
- **EU customer with reverse charge:** no VAT (category AE), the reverse charge note is added.
- **Customer in a third country:** no VAT (category G), the export note is added.

Legal notes are written in the document's language.

A cancellation always uses the tax of the invoice it cancels, as frozen when the invoice was finalized: small-business status, the customer's tax treatment, supply type and kind, and the percent and category of the invoice's tax rates. Changes made since then – switching to regular taxation, a customer's new reverse-charge status, an edited rate – do not change the cancellation, neither its totals nor its e-invoice. Rates the invoice didn't use (added later) count with their current values.

## Finalizing

Finalizing turns a draft into an open document (a cancellation into a closed one). In one step openbill

1. checks the compliance profile of the document type (see below) and stops with a list of what is missing,
2. assigns the next number of the number range,
3. freezes the master data the document uses (organization, customer, contact, tax rates, units, template, custom field definitions and the legal note texts) in a snapshot,
4. stores the totals,
5. renders the PDF with the document's template and archives it; e-invoices also get the EN 16931 XML, embedded in a PDF/A-3b (see [E-invoices](/en/e-invoice)).

If any step fails – also a template error or the PDF service not answering – nothing changes: the document stays a draft and the number stays free.

After finalizing a document is **locked**. Only its status, the payment date and the link to its cancellation can still change. Later changes to customers, tax rates, units, templates or custom fields do not affect it, because it is shown and computed from its snapshot. To correct an invoice, cancel it and create a new one.

Downloads of a finalized document always deliver the archived PDF (and XML), checked against the SHA-256 checksum stored when it was archived. A draft can be downloaded too: its PDF is rendered on the fly, marked "Draft" on every page and not archived. See [Templates](/en/templates) for how documents are rendered.

The lock is enforced by the database too: writes that change a finalized document, its groups or positions, and any change to snapshots or archived files are refused, whichever way they arrive. A finalized document never goes back to draft.

### Compliance profiles

| Profile | Checks |
|---|---|
| Basic | date, customer, at least one item, title, tax rate (unless small business) and unit of every item, required custom fields |
| E-invoice (EN 16931) | everything from Basic, plus organization name, full address, VAT ID or tax number, VAT ID or register number (with regular taxation the VAT ID is required for reverse charge and exports of goods, the register number for services to customers outside the EU) and IBAN, full customer address, the customer's VAT ID for reverse charge, service date, due date (invoices), a unit code for every unit and no quantity 0 |

The e-invoice profile can only be chosen for invoices and cancellations.

## Document chain

Documents can be converted along the chain:

- an **accepted** offer → order confirmation or invoice,
- an order confirmation (not a draft) → invoice,
- an open or paid invoice → cancellation.

The new document is a draft with the customer, contact, groups, positions and texts of its source. Optional positions are dropped, groups that end up empty are dropped. Custom field values move along when the field is defined for the target type too; other values are dropped and reported. Every document knows its source, and an invoice knows the cancellation that cancelled it.

A cancellation copies the positions of its invoice with negative quantities. An invoice has at most one cancellation **draft** at a time; asking again returns it. A cancellation always belongs to the customer of its invoice; its customer cannot be changed.

A cancellation must credit an amount (its total is below 0) and at most what is left of the invoice: the invoice total minus its earlier finalized cancellations. Otherwise the editor shows it as missing information and finalizing stops (`cancellation_not_credit`, `cancellation_exceeds_invoice`). To cancel only part of an invoice, reduce the positions or quantities of the cancellation draft before finalizing it (**partial cancellation**):

- A cancellation that covers the rest makes the invoice **cancelled**; a cancelled invoice can no longer be marked as paid or cancelled again.
- A partial cancellation leaves the invoice open (or paid). From then on it counts with what is left of it – in the open, overdue and paid (this month/year) figures of the overview, the open amounts of the customer list, the document list (“after cancellations …”) and its sum for open or overdue invoices – and it can still be marked as paid or cancelled again, until it is covered.

Duplicating creates a new draft dated today without number and without chain. Cancellations cannot be duplicated.

## Number ranges

Every document type has its own number range with a pattern:

| Placeholder | Meaning |
|---|---|
| `{YYYY}` | year of the document date |
| `{YY}` | two-digit year |
| `{MM}` | month |
| `{0000}` | running number, padded to the number of zeros |

Defaults: `Q-{YYYY}-{0000}` (offers), `OC-{YYYY}-{0000}` (order confirmations), `INV-{YYYY}-{0000}` (invoices), `CN-{YYYY}-{0000}` (cancellations), each reset yearly.

- With a **yearly reset** every year has its own counter; a backdated document gets the next number of its own year. The pattern must then contain `{YYYY}` or `{YY}`.
- Numbers are assigned while the number range is locked, so two documents finalized at the same moment never get the same number.
- If a number already exists (for example after the pattern or the counter was changed by hand), it is skipped.

## Activity log

Every change to a document is logged with who made it (user, API token or the system; for a token also the user it belongs to, which stays in the log after the token is deleted): created, updated, finalized, status changed, converted, cancelled, duplicated, deleted. Entries of deleted drafts stay in the log.

## In the app

### Overview

![The overview with open amounts, what needs attention and recently edited documents](/screenshots/en/overview.png)

After logging in you land on the overview. Four figures sum up the money side: open invoices, how much of that is overdue, open quotes, and what was paid this month (with the total since the start of the year). The figures of open invoices and quotes open the matching filtered list. **Needs your attention** lists overdue invoices first, then documents whose email failed or hangs in the queue (the row opens the entry in the [email log](/en/email#mail-log)), then open quotes whose validity ends within seven days or has ended, then drafts: first those generated from a [recurring template](/en/recurring-documents) ("Generated from a template"), then the others. **Recently edited** shows the six documents changed last.

### Document list

![The document list, filtered by type, status, customer and date](/screenshots/en/documents.png)

**Documents** shows all documents, newest first and grouped by month. Filter by type (each pill shows how many documents that type has under the other filters), by status, by customer and by document date (from/to), and search number and customer name. The status filter also offers **Overdue**: open invoices past their due date. Every filter is part of the address, for example `/en/documents?type=invoice&status=overdue` or `/en/documents?date_from=2026-01-01&date_to=2026-03-31`, so a filtered list can be bookmarked, shared and reached again with the browser's back button. The list loads 50 documents at a time (**Load more**); the line below it counts all matching documents and sums their gross amounts. [Text documents](/en/text-documents) (filter **Texts**) show their title when they have no customer and no amount, and they are not part of the sum.

### New document

**New document** in the sidebar – or the key **N** anywhere, as long as you are not typing in a field – opens a dialog: choose the type and the customer (or choose the customer later), and openbill creates a draft with the defaults of the document type. Cancellations are not created here; they always come from an invoice. A [text document](/en/text-documents) needs no customer. The new draft opens in the document editor.

### Document editor

![The editor of a draft invoice with position groups and the live preview (a German invoice of the demo company)](/screenshots/en/editor.png)

Every document opens in the editor: the form on the left, a live preview on the right (below the form on narrow screens). The preview shows the pages exactly as the PDF will look – openbill renders header, content and footer on the server with the document's template and only splits them into pages in the browser. **Areas** outlines header, content and footer on every page. The preview can be hidden and shown again; the choice is remembered in this browser.

- **Header fields:** customer, contact (the customer's default contact is preselected), date, valid until (quotes), service period (invoices and cancellations), due date (invoices), document language and template, plus the document's custom fields. A cancellation always keeps the customer of its invoice.
- **Positions:** organize positions in groups, each with its subtotal. Drag groups and positions by their handle – also with the keyboard: focus the handle, press Space, move with the arrow keys, press Space again. A position is a service, a text line or, in quotes, an optional service that is shown but not added to the total. While you type a title, openbill suggests positions from earlier documents with their price, unit and tax rate. Numbers can be typed with a comma or a dot (`12,5` or `12.5`); invalid input is marked and not saved. **Add discount** in the menu of a position adds a discount line below it: the value, `%` or `€`, and the line amount it is taken from; the × removes it again. Removing a group or a position can be undone from the message that appears.
- **Texts:** introduction and closing text, typed or inserted from text blocks.
- **Email:** in a draft, the section *Email* holds the subject and text of the mail (see [mail text](#mail-text)); empty fields use the defaults of the document type. **Insert text block** offers the text blocks of the kind *Email* first. Below, openbill shows the mail as it will be sent, rendered from the saved state, or the Liquid error with its line.
- **Totals and check:** net, VAT per rate, total, optional positions and legal notes come from the server, as do the line and group totals. The check panel lists what the document's compliance profile still requires; click an entry to jump to the field. Entries about the customer link to the customer; entries about your organization open the organization settings at the right field.
- **Saving:** changes are saved automatically shortly after you stop typing; the header shows *Unsaved*, *Saving …* and *Saved*. Leaving the page or closing the tab saves first. Logging out saves too and sends deletions still waiting for their undo message, waiting at most three seconds for both; a message says that you are being logged out. If your session had ended already, logging out simply takes you to the login. If logging out fails (for example without a connection, or without an answer within ten seconds), you stay signed in, editing and saving go on, and a message says so. If saving fails because of the connection, openbill tries again on its own (or right away with **Try again**); invalid input is marked at its field. If the document was finalized or deleted elsewhere in the meantime (another tab, the API or MCP), the editor stops saving and says so. Two people editing the same draft at the same time overwrite each other's changes – the last save wins. If your session has expired, openbill keeps the changes since the last save in this tab and sends you to the login; open the document again after logging in (as the same person, within a day) and they are back and get saved. If the draft was changed in the meantime (for example over the API), the newer state stays and a message says that your changes were not restored. Known limits: if the tab is closed while a save is still on its way, in rare cases the older save can arrive last; very large drafts (several hundred positions) cannot be sent at all while the tab closes.
- **Actions:** **Finalize** asks for confirmation and names the number the document will get; with missing required details it jumps to the first one instead. Finalized documents are read-only. Depending on the status you can change it (for example *Mark as accepted*, *Mark as paid*), convert a document along the chain, cancel an invoice, duplicate a document, download the PDF (drafts with a watermark) and delete a draft – with **Undo** while the message is visible.
- **Sending:** a finalized quote, order confirmation, invoice or cancellation has the button **Send**. The dialog is filled in with the recipient (the email of the contact, otherwise of the customer; several addresses separated by commas), the rendered subject and text and the attachments – the archived PDF, the XML of an e-invoice and the frozen attachments of a quote. **Copy to me** sends a blind copy to the reply-to address. A changed subject or text applies to this one mail only. If sending is not set up or the reply-to address is missing, **Send** is disabled and the card **Sending** links to the settings. The card lists every mail of the document with status (*Queued*, *Sent*, *Failed*), recipients, time and the last error; it updates itself while a mail waits in the queue. **Send again** queues a failed mail once more with the same content, a sent mail offers its `.eml` for download, and **In the log** opens the entry in the email log. Under the heading the editor shows *Sent on … to …*. Details: [Email](/en/email).

![The dialog for sending a finalized invoice, prefilled with recipient, subject, text and attachments](/screenshots/en/send-dialog.png)

![The card Sending of a finalized invoice with a sent mail](/screenshots/en/mails-card.png)

- **Recurring:** **More actions → As recurring template** (every document but a cancellation) turns a copy of the document into the template of a [recurring document](/en/recurring-documents). The editor of a template shows the card **Recurrence** instead of **Finalize**; a draft generated from a template names the template and its period above the form.
- **Chain and e-invoice:** above the form, the chain links the quote, order confirmation, invoice and cancellation that belong together. With the e-invoice profile, the tab **E-invoice** shows the XML of a finalized invoice or cancellation (copy or download); for drafts it explains that the XML is created when finalizing.

### Customers

![A customer with contacts and custom fields](/screenshots/en/customer.png)

**Customers** lists all customers with their default contact and what is open: the sum of their open invoices, overdue ones marked. The search looks through name, number and email.

A customer's page holds the master data, the **tax treatment** (domestic; EU with VAT ID, which means reverse charge; third country), the **Customer** kind (business or private person), for customers outside the EU **What you supply**, the customer's custom fields, the **contacts** and the customer's documents. Contacts are edited in a side panel; one of them is the default that new documents use. All changes, contacts included, are saved together with **Save**:

- Mistakes are shown at the field they belong to (or at the contact), and nothing is saved until everything is valid.
- Leading and trailing spaces are removed; an empty customer number gets the next number of the customer number range ([Settings](/en/settings#customers)).
- Leaving the page with unsaved changes asks first.
- A customer with finalized documents cannot be deleted.

**Customer** says whether the customer is a business (default) or a private person. For customers outside the EU, **What you supply** and **Customer** decide the tax: services to businesses are not taxable in Germany (category `O`), services to private persons keep the regular rate, goods are tax-free exports (`G`). Existing third-country customers were set to goods when the option was introduced, so their drafts keep the previous treatment.

### Templates, custom fields and settings

Templates, custom fields and settings have their own pages: see [Templates](/en/templates#template-editor), [Custom fields](/en/custom-fields) and [Settings](/en/settings).

### Appearance and language

![The editor in dark mode](/screenshots/en/editor-dark.png)

The account menu at the bottom of the sidebar switches between light, dark and the system setting (remembered per browser) and between English and German. The sidebar can be collapsed to icons; on small screens it opens from the menu button.

## Demo data

For development and trying things out:

```bash
ddev artisan db:seed --class=DemoSeeder
```

This **replaces all business data** (documents, customers, custom fields, tax rates, units, text blocks, templates, number ranges) with the fictional company Studio Nordlicht and its customers. User accounts stay.
