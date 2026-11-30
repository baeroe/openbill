# Recurring documents

Framework contracts, monitoring and maintenance fees run for years. A **recurring document** creates the same invoice (or quote, order confirmation or text document) on fixed dates: openbill copies a **template** into a new **draft**, fills in the date and the service period, and you check and finalize the draft by hand. Nothing is finalized or sent automatically; you can still change the draft, for example add hours worked on top of a flat fee.

## Create a template

There are two ways:

- **Recurring → New template:** choose the document type (invoice, quote, order confirmation or text document; never a cancellation), optionally the customer, and the plan (see below). The template opens in the document editor; fill in texts and positions like in any draft.
- **From a document:** in the editor of any document except a cancellation, **More actions → As recurring template** copies the document (also a finalized one) with its groups, positions, discounts and custom fields into a new template. The document itself stays unchanged.

The template is a hidden document: it does not appear in the document list, the overview or any total, it never gets a number and it is never finalized. You edit it in the normal editor; changes apply to the drafts generated from then on, never to earlier ones.

The page **Recurring** lists all plans with customer, type, interval, next run, state (active, paused, ended), the last error and how many documents were generated. Filter it by customer; click a plan to open its template.

![The page Recurring with the monthly plan Monitoring for Hafenkontor Lindqvist](/screenshots/en/recurring.png)

## Interval and period

A plan has:

- **Interval:** every 1 to 24 months (the form offers monthly, every 2 months, quarterly, half-yearly and yearly).
- **Period** in advance or in arrears. It decides which service period a draft covers:
  - **In advance:** the period starts on the run. Run on 1 Nov, monthly → period 1–30 Nov.
  - **In arrears:** the period ends the day before the run. Run on 1 Dec, monthly → period 1–30 Nov.
- **First run** (start) and an optional **end**: runs after the end are not generated, then the plan has ended.

Runs are counted from the first run, so the day of the month does not drift: a plan starting on 31 Jan runs on 28 Feb (29 in a leap year), 31 Mar, 30 Apr, 31 May … Each generated draft is dated on the day it is created; its service period (`service_date` and `service_date_end`) is the plan's period, and the due date or validity follows the defaults of the document type.

**Start, interval and timing are fixed after the first run.** Changing them later would leave gaps or create the same period twice. To change the rhythm, set an end on the plan and create a new one from the template (**More actions → As recurring template** in the template's editor). Name and end can be changed at any time; extending an ended plan continues with the first run from today.

## Placeholders

Texts in the template can contain placeholders. They are replaced in the generated draft, the template keeps them:

::: v-pre
| Placeholder | English | German |
|---|---|---|
| `{month}` | November (month of the period start) | November |
| `{year}` | 2026 (year of the period start) | 2026 |
| `{period}` | Nov 1, 2026 – Nov 30, 2026 | 01.11.2026 – 30.11.2026 |
:::

::: v-pre
The language is the document's language. Placeholders work in the introduction and closing text, group titles, position names and descriptions, the title and text of a text document, the [mail subject and text](/en/documents#mail-text) and custom fields of the types text and long text. Other words in braces stay as they are. Example: a position `Monitoring {month} {year}` becomes `Monitoring November 2026`. Liquid in the mail text is left alone: `Monitoring {month} {year} – {{ document.number }}` becomes `Monitoring November 2026 – {{ document.number }}`, and the number is filled in when the mail is rendered.
:::

## The card “Recurrence”

The editor of a template shows the card **Recurrence** instead of **Finalize**: the plan's fields, the next three runs with their periods and the last generated documents with links. There you can

- **Generate now:** creates the draft of the next run right away, also when it lies in the future (for example to send an invoice earlier). The plan then moves on to the run after it. A message links to the new draft.
- **Pause** and **Resume**: a paused plan generates nothing. Resuming continues with the first run from today; **paused periods are not caught up**.
- **Delete plan:** deletes the plan and its template after a confirmation. Generated documents stay as they are and show “template deleted”.

![The editor of the template Monitoring with the card Recurrence](/screenshots/en/recurring-template.png)

A generated draft shows a note above the form: “Generated from the template … for …” with a link to the template.

## Catching up

openbill generates due drafts once an hour (Laravel's scheduler; it runs inside the Docker image, see [Setup](/en/setup)). If the instance was down for a while, the next run **catches up every missed run**, one draft per period, each dated on the day it is created. Each period gets at most one draft, even if two scheduler runs overlap. That is the difference to pausing: missed runs are caught up, paused ones are not.

If generating fails (for example because the database could not be reached), the plan keeps its next run, the error appears in the list and on the card, and the next hourly run tries again.

## Time zone

“Today” is the date in UTC. A run on 1 Dec is due from midnight UTC, which is 1:00 in Berlin in winter (2:00 in summer); the first hourly run after that generates the draft.

## API and MCP

Plans are available over the [REST API](/en/api) (`/api/recurring-documents`) and as [MCP](/en/mcp) tools. The content of a template is read and changed like any draft with its `template_document_id`.
