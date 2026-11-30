import { mutate } from 'swr';
import { api } from '@/lib/api';
import { keys } from './keys';
import { invalidate } from './paged';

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

export type SendInput = { to: string[]; subject?: string; body?: string; bcc_self: boolean };

/** The document (its mails, last_sent_at) and the lists reload. */
const settle = (documentId: string) => {
    void mutate(keys.document(documentId));
    void invalidate('/api/documents', [keys.document(documentId)]);
};

export async function sendDocument(documentId: string, input: SendInput): Promise<MailShort> {
    const mail = await api<MailShort>(`${keys.document(documentId)}/send`, { method: 'POST', body: input });
    settle(documentId);
    return mail;
}

export async function retryMail(id: string, documentId: string): Promise<MailShort> {
    const mail = await api<MailShort>(`/api/mails/${id}/retry`, { method: 'POST', body: {} });
    settle(documentId);
    return mail;
}

export function sendTestMail(): Promise<MailShort> {
    return api<MailShort>('/api/organization/test-mail', { method: 'POST', body: {} });
}
