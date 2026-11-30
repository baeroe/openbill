import { mutate } from 'swr';
import { api } from '@/lib/api';
import { keys } from './keys';
import { invalidate, usePagedList, type PagedList } from './paged';
import type { DocumentType } from './types';

export type MailStatus = 'queued' | 'sent' | 'failed';

/** Short form of a mail in DocumentResource.mails (MailResource::short). */
export type MailShort = { id: string; status: MailStatus; to: string[]; subject: string; error: string | null; sent_at: string | null; created_at: string | null };

/** GET /api/documents/{id}/mail-preview (PreviewMail): the rendered mail of the stored document. */
export type MailPreview = {
    to: string[];
    reply_to: string | null;
    subject: string;
    body: string;
    attachments: { filename: string; kind: 'pdf' | 'xml' | 'attachment' }[];
    can_send: boolean;
    reason: string | null;
    errors: { path: string; line: number | null; message: string }[];
};

export type MailKind = 'document' | 'test';

/** GET /api/mails/{id} (MailResource): a row of the mail log. */
export type Mail = MailShort & {
    kind: MailKind;
    document_id: string | null;
    document: { id: string; type: DocumentType; number: string | null; customer_id: string | null } | null;
    from: string;
    from_name: string;
    bcc: string[];
    reply_to: string;
    body: string;
    attachments: { filename: string; kind: 'pdf' | 'xml' | 'attachment'; document_id: string; sha256: string }[];
    attempts: { at: string; error: string }[];
    message_id: string | null;
    server_response: string | null;
    eml_sha256: string | null;
    eml_url: string | null;
    retry_of_id: string | null;
    actor_type: string;
};

/** Filters of the mail log (GET /api/mails); null = any. */
export type MailFilters = {
    status: MailStatus | null;
    kind: MailKind | null;
    customer_id: string | null;
    q: string | null;
    date_from: string | null;
    date_to: string | null;
};

export function useMailList(filters: MailFilters): PagedList<Mail> {
    return usePagedList<Mail>((page) => keys.mails(filters, page));
}

export type SendInput = { to: string[]; subject?: string; body?: string; bcc_self: boolean };

/** The document (its mails, last_sent_at), the document lists and the mail log reload. */
const settle = (documentId: string | null) => {
    void invalidate('/api/mails');
    if (documentId === null) return;
    void mutate(keys.document(documentId));
    void invalidate('/api/documents', [keys.document(documentId)]);
};

export async function sendDocument(documentId: string, input: SendInput): Promise<MailShort> {
    const mail = await api<MailShort>(`${keys.document(documentId)}/send`, { method: 'POST', body: input });
    settle(documentId);
    return mail;
}

export async function retryMail(id: string, documentId: string | null): Promise<MailShort> {
    const mail = await api<MailShort>(`/api/mails/${id}/retry`, { method: 'POST', body: {} });
    settle(documentId);
    return mail;
}

export async function sendTestMail(): Promise<MailShort> {
    try {
        return await api<MailShort>('/api/organization/test-mail', { method: 'POST', body: {} });
    } finally {
        // a failed test mail is a row of the log too
        void invalidate('/api/mails');
    }
}
