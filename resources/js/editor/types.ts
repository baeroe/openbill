import type { DocumentDetail } from '@/api/types';

/** The editable part of a document, held in the editor store. */
export type Draft = Pick<
    DocumentDetail,
    'id' | 'type' | 'status' | 'date' | 'customer_id' | 'contact_id' | 'service_date' | 'service_date_end' | 'due_date' | 'valid_until' | 'intro' | 'closing' | 'template_id' | 'locale' | 'custom' | 'groups' | 'title' | 'body' | 'slug' | 'is_public'
> & {
    /** Quotes and confirmations: short names of the text documents to attach. */
    attachments?: string[];
    /** All types but text: subject and text of the mail ('' = the default of the document type). */
    mail_subject?: string;
    mail_body?: string;
};

/** Body of PATCH /api/documents/{id} and the "draft" of POST /api/render: every draft field, groups replace all groups. */
export type DraftPayload = Omit<Draft, 'id' | 'type' | 'status'>; // title, body, slug and is_public are sent for text documents only

/** Local id → id the server gave the group or position. */
export type IdMap = Record<string, string>;

/** saved/dirty/saving: normal; error: retrying; invalid: 422 at fields; locked: finalized elsewhere; gone: deleted elsewhere. */
export type SaveState = 'saved' | 'dirty' | 'saving' | 'error' | 'invalid' | 'locked' | 'gone';
