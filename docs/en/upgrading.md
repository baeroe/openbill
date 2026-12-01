# Upgrading

Make a [backup](/en/backup) first, then:

```bash
docker compose pull
docker compose up -d
```

With the [standalone compose file](/en/setup#quick-start-paste-and-deploy) in Dockge or Portainer: update the stack (Dockge: Update) or pull the image again and redeploy it (Portainer).

On start openbill migrates the database, installs the built-in templates of the new version and rebuilds its caches. Data in the volumes stays. `docker compose restart` alone keeps the old image.

- **Pinned version:** change `OPENBILL_IMAGE` in `.env` first (e.g. `baeroe/openbill:0.2.0`), or the `image:` line of the standalone compose file.
- **Compose file:** the notes below say when `docker-compose.yml` changed (for example new MariaDB or Gotenberg versions). Download it again and keep your own changes:
  `curl -fsSLO https://raw.githubusercontent.com/baeroe/openbill/main/docker-compose.yml`
  With the standalone compose file, paste the new [docker-compose.standalone.yml](https://github.com/baeroe/openbill/blob/main/docker-compose.standalone.yml) and copy your values from the block at the top into it.
- **MariaDB:** patch versions upgrade themselves on start (`MARIADB_AUTO_UPGRADE`). A new major version only comes with a note here.
- **Going back:** migrations are not rolled back. Restore the backup and pin the old version.

All versions and their changes: https://github.com/baeroe/openbill/releases

## Notes per version

<!-- absolute links only: each section becomes the notes of the GitHub release (scripts/release-notes.sh) -->

### 0.7.0

- **E-invoice by default:** new installations start invoices and cancellations on the compliance profile `en16931` (EN 16931 e-invoice); quotes and order confirmations stay on `basic`. Existing installations are **not** switched (a migration only changes an instance without any document). From 1 Jan 2027 businesses in Germany with more than €800,000 turnover in the previous year must issue e-invoices to other businesses, from 1 Jan 2028 all (small businesses are exempt): check the profile of invoices and cancellations under Settings → Document types yourself. As long as one of them is on `basic`, that page shows a note. https://openbill.dev/en/e-invoice#mandatory
- **Mail text:** quotes, order confirmations, invoices and cancellations have a mail subject and text (Liquid, plain text), with defaults per document type (subject and a text block of the new kind *Email*) and built-in texts in English and German. Recurring templates replace their placeholders in it. `GET /api/documents/{id}/mail-preview` renders it. The organization has a reply-to address. A migration adds the columns; sending follows in a later step. https://openbill.dev/en/documents#mail-text
- **`MAIL_FROM_ADDRESS`** has no made-up default anymore: without it openbill reports mail as not configured.
- **Sending by email:** finalized documents can be mailed (REST `POST /api/documents/{id}/send`, MCP `send-document`), every mail is kept in an immutable mail log with `.eml`, Message-ID and the answer of the mail server (`GET /api/mails`, MCP `list-mails`). A migration adds the table `mails`. https://openbill.dev/en/email
- **Queue worker:** the image now runs `php artisan queue:work` next to the scheduler and uses `QUEUE_CONNECTION=database` (was `sync`). Nothing to change in the Compose file; your own PHP server needs a running `php artisan queue:work`. https://openbill.dev/en/setup#email
- **New variables** `MAIL_MAILER` (default `log`, sends nothing), `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` in both Compose files and `.env.docker.example`. Take them over into your Compose file if you copied it.
- **New token ability `documents:send`:** existing tokens cannot send; give an agent a new token with it.
- **Sending in the app:** the editor of a draft has the section *Email* (subject, text, text blocks, rendered result); finalized documents have **Send** (dialog with recipients, copy to me, subject, text and attachments) and the card **Sending** with every mail, **Send again** and the `.eml`. Settings: reply-to address, test mail and mail status (Organization), mail defaults per document type, the ability *Send documents* for new tokens. https://openbill.dev/en/documents#document-editor
- **Email log:** the new page **Email log** in the navigation lists every mail with filters and a detail (attachments with SHA-256, Message-ID, server answer, attempts, `.eml`, **Send again**); the overview shows failed and stuck mails and links to their entry. The demo data contain a failed mail. https://openbill.dev/en/email#mail-log

### 0.6.0

- **Recurring documents:** a template creates the same invoice, quote, order confirmation or text document on fixed dates as a normal draft (interval in months, in advance or in arrears, start, optional end, pause). The draft gets today's date and the service period; placeholders `{month}`, `{year}` and `{period}` are replaced; you check and finalize it by hand. New page **Recurring**, the card **Recurrence** in the editor of a template, **As recurring template** in the menu of a document; REST API `/api/recurring-documents` and four MCP tools. The overview shows generated drafts as *Generated from a template*. https://openbill.dev/en/recurring-documents
- **Scheduler:** the image now runs Laravel's scheduler as a service next to nginx and PHP-FPM; it creates due drafts once an hour and catches up missed runs. Nothing to add to the compose files. Without the image, start it yourself (cron `schedule:run` or `schedule:work`). https://openbill.dev/en/setup#services
- A database migration creates the table `recurring_documents` and adds `is_template`, `recurring_document_id` and `recurring_period_start` to `documents` (the lock trigger is re-created with them); it runs on start. Existing documents are not touched.
- No changes to the compose files.

### 0.5.0

- **Text documents:** a new document type `text` for terms and conditions, service descriptions and small contracts: title and Markdown text, optionally a customer, a short name and the flag public. They are numbered `T-{YYYY}-{0000}`, finalized to the status closed and never count in sums or figures. Available in the editor (new document → text document), the REST API and MCP (`type: text`, `title`, `body`, `slug`, `is_public`). https://openbill.dev/en/documents#text-documents
- **Text blocks:** a new kind `clause` for reusable clauses.
- **Templates:** the built-in templates Klar, Kante and Leise (now 1.2.0) set a text document as title and text, without table, sums, payment info and legal notes; Liquid has `document.title` and `document.body` (HTML made from the Markdown, only for `text`), the sample scenario `text_document` shows it. **Your own templates** without `documentTypes` also apply to text documents and show their empty table: add `{% if document.type == "text" %}…{% endif %}` or limit them with `documentTypes`. https://openbill.dev/en/templates#text-documents
- The keys `title` and `body` are now reserved for document fields. An existing custom document field with one of these keys is hidden by the core value in templates for text documents (only there; other types don't have these values).
- **Public link:** a finalized text document that is public and has no customer is readable without login at `/legal/<short name>` (newest version) and `/legal/<short name>/<number>` (one version). Check that your reverse proxy lets `/legal/` through without login. `DocumentResource` has `public_url` and `public_latest_url`. https://openbill.dev/en/text-documents#public-link
- **Attachments:** quotes and order confirmations can name text documents as attachments (by short name). Finalizing freezes the newest version of each, the PDF names it with number and link, and every attachment stays a PDF of its own. Default per document type under Settings → Document types. The built-in templates are now 1.3.0 (a line *Attachments* above the closing text). **Custom templates:** `document.attachments` is a new core key for quotes and confirmations; a custom document field with the key `attachments` is overridden by it there. https://openbill.dev/en/text-documents#attachments-to-quotes
- A database migration adds the columns `title`, `body`, `slug` and `is_public` to `documents` (the lock trigger is re-created with them) and creates the document type and number range `text`; it runs on start. Existing documents are not touched.
- No changes to the compose files.

### 0.4.0

- **Discount per position:** items and optional items can have a discount, as a percentage (0 to 100 %, 100 % makes the line free) or as a fixed amount in euros. In the editor: **Add discount** in the menu of a position. The line total is quantity × unit price minus the discount; converting, duplicating and cancelling keep it, so a cancellation credits exactly what the invoice charged. A fixed amount larger than the line blocks finalizing. Discounts as positions of their own with a negative price work as before. https://openbill.dev/en/documents#drafts
- **E-invoices:** the discount becomes a line allowance (BG-27) with amount, percentage and base, reason code 95; the line amount is the discounted one. https://openbill.dev/en/e-invoice#discounts
- **REST API and MCP:** positions take and return `discount_type` (`percent`, `amount` or `null`) and `discount_value` (`"10"`, `"50.00"`); `totals.lines` has `before_discount` and `discount` next to `net`. Clients that send `groups` without these keys remove a discount, as with any position field left out. https://openbill.dev/en/api#saving-drafts
- **Templates:** positions have `has_discount`, `discount_type`, `discount_value`, `discount_amount` and `total_before_discount`; `total` is the discounted amount. The built-in templates Klar, Kante and Leise (now 1.1.0) show the discount at its position, the word `discount` is in the vocabulary of `t`. Your own templates keep working, but show only the discounted `total` until you add the discount: https://openbill.dev/en/templates#discounts
- These keys are now reserved for position fields: `has_discount`, `discount_type`, `discount_value`, `discount_amount`, `total_before_discount`. A custom position field with one of these keys is hidden by the discount in templates.
- The sample invoice `long_invoice` has two discounted lines.
- A database migration adds the columns `discount_type` and `discount_value` to `positions`; it runs on start. Existing positions have no discount, finalized documents keep their totals.
- No changes to the compose files.

### 0.3.1

- **Security update:** PHP 8.4.27 fixes two critical remote code execution vulnerabilities in PHP itself (CVE-2026-109618, CVE-2026-109619) that can be exploited without logging in. Update now: https://www.php.net/archive/2026.php#2026-10-21-5
- The image is now based on `serversideup/php` v5.0.2 (before: v4.5.1, PHP 8.4.23). It also brings nginx 1.30.6 with fixes for five nginx vulnerabilities.
- `TRUSTED_PROXY=off`: nginx no longer rewrites the client IP itself, only `TRUSTED_PROXIES` decides about forwarded headers, as before. No change for setups with a reverse proxy in front: https://openbill.dev/en/reverse-proxy
- Upgrade: `docker compose pull && docker compose up -d`
- No changes to the compose files.

### 0.3.0

- **GiroCode on invoices:** templates get `document.payment_qr`, an EPC QR code (SVG data URL) that banking apps scan to fill in the SEPA transfer: your organization name and IBAN/BIC, the total and the invoice number as reference. It is only filled for finalized invoices with a total above zero and an IBAN in the organization settings. The built-in templates do not print it; add it to your own template: https://openbill.dev/en/templates#girocode
- New Liquid filter `iban` prints an IBAN in groups of four (`org.iban | iban`).
- `payment_qr` is now a reserved key for document fields: a custom document field with this key is hidden by the GiroCode in templates.
- No changes to the compose files.

### 0.2.1

- The **New document** dialog only offers the types you can create there (offer, order confirmation, invoice). Cancellations still come from an invoice; the greyed-out card is gone, and the remaining cards have room for their names.
- Template gallery: the buttons of a card wrap on narrow cards instead of running out of the card.
- No changes to the compose files.

### 0.2.0

- **Customer numbers are configurable:** new section Settings → Customers with a number range like the document types (placeholders `{YYYY}`, `{YY}`, `{MM}`, `{0000}`, optional yearly reset, next value, live preview). New customers without a number get the next number of this range; numbers typed by hand stay as they are. On update the range continues the numbers handed out so far (for example `K-1004` → `K-{0000}` from 1005, otherwise `C-{0000}` from 1001), so nothing changes until you change the pattern. Details: https://openbill.dev/en/settings#customers
- REST API: `GET/PATCH /api/customer-numbering` and `GET /api/customer-numbering/preview`; the MCP tool `get-settings` also returns `customer_numbering`.
- The next number shown in the document type settings now skips numbers that already exist, like finalizing does.
- No changes to the compose files.

### 0.1.1

- **Compose file changed:** openbill's port `7739` is now published on all addresses of the host (as `7739:8080`), not only on `127.0.0.1`. A reverse proxy in a container, like Nginx Proxy Manager in Dockge, can now forward to `<server>:7739` (before, it got `502 Bad Gateway`). Download `docker-compose.yml` or paste the new `docker-compose.standalone.yml` again. With `OPENBILL_BIND=127.0.0.1` in your `.env`, the port stays local. Hardening options: https://openbill.dev/en/reverse-proxy
- Documentation: disclaimer (no tax or legal advice, no warranty) in the README, setup and e-invoice pages.

### 0.1.0

- First release: quotes, order confirmations, invoices and cancellations with custom fields on every level, line items in groups, Liquid templates (Klar, Kante, Leise and your own, with the template toolkit), EN 16931 e-invoices as PDF/A-3 with embedded XML, a REST API and an MCP server, in English and German.
- Image `baeroe/openbill:0.1.0` for `linux/amd64` and `linux/arm64`. Runs as Docker Compose stack with MariaDB 11.4 and Gotenberg 8, see [Setup](https://github.com/baeroe/openbill/blob/main/docs/en/setup.md).
- Documentation: https://openbill.dev/
