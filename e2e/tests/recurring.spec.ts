import { expect, test } from '@playwright/test';
import { fillRow, settle, today } from './editor-helpers';
import { apiDelete, apiGet } from './helpers';

type Doc = {
    id: string;
    locale: string;
    service_date: string | null;
    service_date_end: string | null;
    recurring_document_id: string | null;
    groups: { positions: { title: string }[] }[];
};

/** YYYY-MM-DD plus months minus one day, like an advance period of the plan (start on day 1–28, no capping needed here). */
function periodEnd(start: string, months: number): string {
    const [y, m, d] = start.split('-').map(Number);
    const end = new Date(Date.UTC(y, m - 1 + months, d - 1));
    return end.toISOString().slice(0, 10);
}

test('recurring template from an invoice: placeholder position, generate now, draft with month and period', async ({ page }) => {
    const name = `Monitoring e2e ${Date.now()}`;
    // a finalized demo invoice of Hafenkontor Lindqvist (German documents)
    await page.goto('/en/recurring');
    const [invoice] = (await apiGet(page, '/api/documents?type=invoice&status=paid&itemsPerPage=1')) as { id: string }[];
    const invoiceId = invoice.id;

    await page.goto(`/en/documents/${invoiceId}`);
    await page.getByRole('button', { name: 'More actions' }).click();
    await page.getByRole('menuitem', { name: 'As recurring template' }).click();
    const dialog = page.getByRole('dialog', { name: 'Create a recurring template' });
    await dialog.getByRole('textbox', { name: 'Name' }).fill(name);
    await dialog.getByRole('button', { name: 'Create template' }).click();
    await expect(page).not.toHaveURL(new RegExp(invoiceId));
    await expect(page).toHaveURL(/\/en\/documents\/[0-9a-z]{26}$/);
    const templateId = page.url().split('/').pop()!;
    const card = page.getByTestId('recurring-card');
    await expect(card).toContainText('Active');
    // a template is never finalized and has no PDF
    await expect(page.getByRole('button', { name: 'Finalize', exact: true })).toHaveCount(0);

    // a loose position with placeholders
    await page.getByRole('button', { name: 'Add position' }).last().click();
    const rows = page.locator('[data-position-row]');
    const index = (await rows.count()) - 1;
    await fillRow(page.locator('body'), index, 'Monitoring {month} {year}', '1', '250');
    await settle(page);

    const template = (await apiGet(page, `/api/documents/${templateId}`)) as Doc & { is_template: boolean };
    expect(template.is_template).toBe(true);

    await card.getByRole('button', { name: 'Generate now' }).click();
    await page.getByRole('button', { name: 'Open' }).click();
    await expect(page).not.toHaveURL(new RegExp(templateId));
    const draftId = page.url().split('/').pop()!;

    const start = today();
    const end = periodEnd(start, 1);
    const draft = (await apiGet(page, `/api/documents/${draftId}`)) as Doc;
    const month = new Date(`${start}T12:00:00Z`).toLocaleDateString(draft.locale, { month: 'long', timeZone: 'UTC' });
    expect(draft.service_date).toBe(start);
    expect(draft.service_date_end).toBe(end);
    expect(draft.groups.flatMap((group) => group.positions.map((position) => position.title))).toContain(`Monitoring ${month} ${start.slice(0, 4)}`);
    await expect(page.getByText('Generated from the template')).toBeVisible();
    await expect(page.getByRole('link', { name })).toHaveAttribute('href', `/en/documents/${templateId}`);

    // the list shows the plan; clean up (the document list specs count the demo invoices)
    await page.goto('/en/recurring');
    const row = page.getByRole('link', { name: new RegExp(name) });
    await expect(row).toContainText('Monthly');
    await expect(row).toContainText('Active');
    await apiDelete(page, `/api/recurring-documents/${draft.recurring_document_id}`);
    await apiDelete(page, `/api/documents/${draftId}`);
});
