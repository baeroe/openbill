import { expect, test } from '@playwright/test';
import { fillRow, finalize, heading, newDocument, settle } from './editor-helpers';

/**
 * Mailpit API: MAILPIT_URL, else the one of the Compose stack (e2e/docker-compose.e2e.yml, http://localhost:8025) or the
 * Mailpit of DDEV next to the app (https, port 8026).
 */
const mailpit = (baseURL: string) =>
    process.env.MAILPIT_URL ?? (baseURL.startsWith('http://localhost') ? 'http://localhost:8025' : `${baseURL.replace(/:\d+$/, '')}:8026`);

test('a text block of the kind Email is the default of invoices, a finalized invoice is sent with it', async ({ page, baseURL }) => {
    const stamp = Date.now().toString(36);
    const recipient = `kunde-${stamp}@example.com`;

    // an email text block …
    await page.goto('/en/settings/text-blocks');
    await page.getByRole('button', { name: 'Text block', exact: true }).click();
    const drawer = page.getByRole('dialog', { name: 'New text block' });
    await drawer.getByLabel('Name').fill(`Invoice mail ${stamp}`);
    await drawer.getByLabel('Kind').selectOption('mail');
    await drawer.getByLabel('Text').fill(`Hello {{ customer.name }},\n\nhere is invoice {{ document.number }}. Ref ${stamp}`);
    await drawer.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText(`Text block “Invoice mail ${stamp}” saved`)).toBeVisible();

    // … as the default of invoices
    await page.goto('/en/settings/document-types');
    await page.getByLabel('Email text').selectOption({ label: `Invoice mail ${stamp}` });
    await page.getByRole('region', { name: /unsaved/i }).getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText(/Invoice.*saved/)).toBeVisible();

    // a new invoice starts with the text; the preview below renders it
    await newDocument(page, 'Invoice', /Hafenkontor Lindqvist/);
    const section = page.getByRole('region', { name: 'Email' });
    await expect(section.getByRole('textbox', { name: /^Text/ })).toHaveValue(new RegExp(`Ref ${stamp}`));
    await expect(section.getByTestId('mail-preview')).toContainText('Hello Hafenkontor Lindqvist');
    const loose = page.getByRole('group', { name: 'Loose positions' });
    await loose.getByRole('button', { name: 'Add position' }).click();
    await fillRow(loose, 0, 'Workshop', '1', '500');
    await settle(page);
    await finalize(page, 'Invoice');
    await expect(heading(page)).toHaveAccessibleName(/^Invoice /);
    const number = (await heading(page).getAttribute('aria-label'))!.replace('Invoice ', '');

    // send: the dialog is prefilled with the rendered mail and lists PDF and XML
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Send by email' });
    await expect(dialog.getByRole('textbox', { name: /^Text/ })).toHaveValue(new RegExp(`here is invoice ${number}\\. Ref ${stamp}`));
    await expect(dialog.getByText(`${number}.pdf`)).toBeVisible();
    await expect(dialog.getByText(`${number}.xml`)).toBeVisible();
    await expect(dialog.getByRole('textbox', { name: 'To' })).toHaveValue('mira.albers@hafenkontor.example');
    await dialog.getByRole('textbox', { name: 'To' }).fill(recipient);
    await dialog.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(dialog).toBeHidden();

    // the card asks again until the worker sent it; the head says so
    const card = page.getByTestId('mails-card');
    await expect(card.getByText(recipient)).toBeVisible();
    await expect(card.getByText('Sent', { exact: true })).toBeVisible({ timeout: 30_000 });
    await expect(page.getByTestId('last-sent')).toContainText(recipient);

    // it arrived with both attachments
    let received = { MessageID: '' };
    await expect(async () => {
        const response = await page.request.get(`${mailpit(baseURL!)}/api/v1/search?query=${encodeURIComponent(`to:${recipient}`)}`);
        const found = (await response.json()) as { messages: { MessageID: string; Subject: string; Attachments: number; Snippet: string }[] };
        expect(found.messages).toHaveLength(1);
        expect(found.messages[0].Attachments).toBe(2);
        expect(found.messages[0].Snippet).toContain(`Ref ${stamp}`);
        received = found.messages[0];
    }).toPass({ timeout: 15_000 });

    // the card links to the entry of the mail log: Message-ID and attachments as received, the .eml downloads
    await card.getByRole('link', { name: 'In the log' }).first().click();
    await expect(page).toHaveURL(/\/en\/mails\?mail=/);
    const detail = page.getByRole('dialog');
    await expect(detail.getByTestId('mail-detail')).toContainText(received.MessageID);
    await expect(detail.getByText(`${number}.pdf`)).toBeVisible();
    await expect(detail.getByText(`${number}.xml`)).toBeVisible();
    await expect(detail.getByText(/^250 /)).toBeVisible();
    const download = page.waitForEvent('download');
    await detail.getByRole('link', { name: 'Download .eml' }).click();
    const eml = await (await download).path();
    const { readFileSync } = await import('node:fs');
    const raw = readFileSync(eml, 'utf8');
    expect(raw).toContain(`<${received.MessageID}>`);
    expect(raw).toContain(`To: ${recipient}`);
    await detail.getByRole('button', { name: 'Close' }).click();

    // the log finds it by recipient
    await page.getByRole('searchbox', { name: 'Search recipient or subject' }).fill(recipient);
    await expect(page).toHaveURL(/q=kunde-/);
    await expect(page.getByText('1 email', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: new RegExp(recipient) }).click();
    await expect(page.getByRole('dialog').getByTestId('mail-detail')).toContainText(received.MessageID);
});

test('a failed mail shows on the overview and opens its entry in the mail log', async ({ page }) => {
    // DemoSeeder: the mail of RE-…-0041 to Hotel Alpenglück failed three times
    await page.goto('/en');
    const row = page.getByRole('link', { name: /RE-\d{4}-0041 · Hotel Alpenglück.*Email failed/ });
    await expect(row).toBeVisible();
    await row.click();
    await expect(page).toHaveURL(/\/en\/mails\?mail=/);
    const detail = page.getByTestId('mail-detail');
    await expect(detail.getByText('Failed', { exact: true })).toBeVisible();
    await expect(detail.getByText(/Connection could not be established/)).toHaveCount(3);
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Send again' })).toBeVisible();
});
