# Email

openbill mails finalized quotes, order confirmations, invoices and cancellations to the customer: the archived PDF, the e-invoice XML when there is one and the frozen attachments of a quote (for example your terms) as files of their own. Every mail lands in the **mail log**: proof of what went out when and to whom, and the place to find out why a mail did not go out.

## Sending

Before the first mail:

- The server needs `MAIL_MAILER=smtp`, the mail server and `MAIL_FROM_ADDRESS` (see [Setup → Email](/en/setup#email)). Without them sending is refused with `mail_not_configured`.
- The organization needs a reply-to address (**Settings → Organization → Reply to**, otherwise its email). Replies of your customers go there; “copy to me” sends a blind copy to it. Without any address sending is refused with `mail_reply_to_missing`.
- **Settings → Organization → Send test mail** checks the mail server right away.

A mail carries the subject and text of the document (see [mail text](/en/documents#mail-text)), rendered as plain text; for one mail you can send another subject or text. The recipient defaults to the email of the document's contact, otherwise of the customer. Drafts, templates of recurring documents and text documents are never sent.

In the app: **Send** in the editor of a finalized document and the card **Sending** (see [Document editor](/en/documents#document-editor)). Sending only queues the mail; a queue worker sends it a moment later (in the Docker image it runs by itself, see [Setup → Email](/en/setup#email)). Over the REST API: `POST /api/documents/{id}/send` (see [REST API → Email](/en/api#email)); over MCP: `send-document` (see [MCP](/en/mcp#email)).

## Mail log

![The mail log with a sent and a failed mail, the detail of the failed one open](/screenshots/en/mail-log.png)

In the app the log is the page **Email log** in the navigation. It lists every mail, newest first, with time, status, recipients, subject and the document (a link into the editor); filter by status, kind (*Document* or *Test*), customer and period, and search for a recipient or subject. Clicking a mail opens its detail: sender, recipients, reply-to, blind copy, subject and text, the attachments with their SHA-256, Message-ID, the answer of the mail server and every failed attempt with its error. There you download the `.eml` and send a failed mail again. The card **Sending** in the editor and the overview link straight to the entry.

Every mail is a row of the log, test mails too. A row is never changed or deleted: what was frozen when sending (sender, recipients, blind copy, reply-to, subject, text, attachments with their SHA-256, who sent it) stays as it is.

| Status | Meaning |
|---|---|
| `queued` | waiting for the queue worker (or for the next try after an error) |
| `sent` | the mail server accepted the mail |
| `failed` | three tries failed, or an archived file no longer matched its checksum |

The worker tries three times, 1, 5 and 15 minutes apart. Each failed try is kept with its time and error (`attempts`); credentials never appear in it. **Send again** on a failed mail creates a new row with the same frozen content (`retry_of_id` points at the failed one) and queues it; the failed row stays.

`GET /api/mails` lists the log (filters `status`, `kind`, `document_id`, `customer_id`, `date_from`, `date_to`, `q`), `GET /api/documents/{id}` shows `last_sent_at` and the mails of the document. The overview lists documents whose mail failed or has been queued for more than 15 minutes; the row opens the entry in the log.

## Proof

A sent mail keeps:

- `message_id`: the `Message-ID` header, the same in the copy of every recipient.
- `server_response`: the answer of the SMTP server to the mail, e.g. `250 2.0.0 Ok: queued as 4F3D…` – the mail server's receipt.
- the mail exactly as it was sent as `.eml` (`GET /api/mails/{id}/eml`, checked against `eml_sha256`). It lies in the data volume under `mails/<year>/` next to the archived PDFs and is part of the [backup](/en/backup).
- the event `sent` in the activity log of the document (failed mails: `send_failed`).

The attachments are the archived files; their SHA-256 is checked before every try, so a mail can never carry another file than the archived one.

## Troubleshooting

| What you see | Cause | What to do |
|---|---|---|
| `mail_not_configured` | no mail server set up | set `MAIL_*`, restart the stack ([Setup → Email](/en/setup#email)) |
| `mail_reply_to_missing` | the organization has neither a reply-to address nor an email | set one in the settings |
| `queued` for many minutes | the queue worker does not run | image: look at the container log; own server: run `php artisan queue:work` |
| `failed` with `Connection could not be established` | wrong host or port, firewall | check `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, then **Send again** |
| `failed` with `535` or `authentication` | wrong user or password | check `MAIL_USERNAME`, `MAIL_PASSWORD` |
| `failed` with `Archive corrupted` | an archived file is missing or was changed | restore the data volume from the backup |

## Recipients for agents

The session of the app may send to any address. API tokens and MCP agents need the ability `documents:send` (REST also `api:write`, MCP also `mcp`), and may only send to addresses from the master data: the email of the document's customer, of one of its contacts or the reply-to address (compared without case). Any other address is refused with `422` `recipient_not_allowed` at `to.<index>`. This keeps an agent that read a manipulated text from mailing documents to strangers. To mail a new address, add it as a contact of the customer first.

## Limits

- **At least once:** if the worker stops after the mail server accepted a mail but before openbill stored that, the next try sends it a second time. If only storing the `.eml` fails after acceptance, the mail stays `sent` without `.eml` (the server log says so), so it is not sent twice.
- Bounces and read receipts are not tracked: `sent` means accepted by your mail server, not delivered.
- Every send is a new mail; openbill does not stop you from sending the same document twice.
