import { router } from '@inertiajs/react';
import { mutate } from 'swr';
import { api } from '@/lib/api';
import { keys } from './keys';
import { invalidate, usePagedList, type PagedList } from './paged';
import type { DocumentDetail, DocumentType } from './types';

export type RecurringTiming = 'advance' | 'arrears';

/** GET /api/recurring-documents/{id} (RecurringDocumentResource). */
export type RecurringPlan = {
    id: string;
    name: string;
    template_document_id: string | null;
    type: DocumentType | null;
    customer: { id: string; number: string; name: string } | null;
    interval_months: number;
    timing: RecurringTiming;
    start_on: string;
    end_on: string | null;
    next_run_on: string | null;
    paused: boolean;
    paused_at: string | null;
    last_run_at: string | null;
    last_error: string | null;
    generated_count: number;
    next_runs: { run_on: string; period_start: string; period_end: string }[];
    created_at: string | null;
    updated_at: string | null;
};

/** Plan fields of POST and PATCH. */
export type PlanFields = { name: string; interval_months: number; timing: RecurringTiming; start_on: string; end_on: string | null };
/** POST: a new template (type, customer) or a copy of a document. */
export type NewPlan = PlanFields & ({ type: DocumentType; customer_id: string | null } | { from_document_id: string });

export function useRecurringList(customerId: string | null): PagedList<RecurringPlan> {
    return usePagedList<RecurringPlan>((page) => keys.recurringDocuments(customerId, page));
}

/** Lists, the template's page context and the documents (a generated draft) show the change. */
function refresh(): void {
    void invalidate('/api/recurring-documents');
    router.reload({ only: ['context'] });
}

export async function createRecurring(input: NewPlan): Promise<RecurringPlan> {
    const plan = await api<RecurringPlan>('/api/recurring-documents', { method: 'POST', body: input });
    void invalidate('/api/recurring-documents');
    return plan;
}

export async function updateRecurring(id: string, input: Partial<PlanFields>): Promise<RecurringPlan> {
    const plan = await api<RecurringPlan>(keys.recurringDocument(id), { method: 'PATCH', body: input });
    refresh();
    return plan;
}

export async function setRecurringPaused(id: string, paused: boolean): Promise<RecurringPlan> {
    const plan = await api<RecurringPlan>(`${keys.recurringDocument(id)}/${paused ? 'pause' : 'resume'}`, { method: 'POST', body: {} });
    refresh();
    return plan;
}

/** "Generate now": the draft of the next run. */
export async function generateRecurring(id: string): Promise<DocumentDetail> {
    const document = await api<DocumentDetail>(`${keys.recurringDocument(id)}/generate`, { method: 'POST', body: {} });
    await mutate(keys.document(document.id), document, { revalidate: false });
    void invalidate('/api/documents', [keys.document(document.id)]);
    refresh();
    return document;
}

export async function deleteRecurring(id: string): Promise<void> {
    await api<void>(keys.recurringDocument(id), { method: 'DELETE' });
    void invalidate('/api/recurring-documents');
}
