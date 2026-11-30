import { FileText, Send } from 'lucide-react';
import { useRef, useState } from 'react';
import { sendDocument, type MailPreview } from '@/api/mails';
import { Button, Checkbox, Dialog, TextInput, Textarea } from '@/components/ui';
import { ApiError, errorMessage } from '@/lib/api';
import { t } from '@/lib/i18n';
import { toast } from '@/lib/toast';

/** "a@example.com, b@example.com" → the addresses (comma, semicolon or whitespace between them). */
export function parseRecipients(value: string): string[] {
    return value
        .split(/[\s,;]+/)
        .map((address) => address.trim())
        .filter((address) => address !== '');
}

/**
 * Send a finalized document: recipients, copy to the reply-to address, subject and text prefilled with the rendered
 * mail (sent only when changed) and the attachments. Mounted per opening (fresh values).
 */
export function SendDialog({ documentId, preview, onClose }: { documentId: string; preview: MailPreview; onClose(): void }) {
    const [to, setTo] = useState(preview.to.join(', '));
    const [bccSelf, setBccSelf] = useState(false);
    const [subject, setSubject] = useState(preview.subject);
    const [body, setBody] = useState(preview.body);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [pending, setPending] = useState(false);
    // a second click before React rendered `pending` must not queue a second mail
    const sending = useRef(false);

    const submit = async () => {
        if (sending.current) return;
        sending.current = true;
        setPending(true);
        try {
            await sendDocument(documentId, {
                to: parseRecipients(to),
                bcc_self: bccSelf,
                ...(subject !== preview.subject ? { subject } : {}),
                ...(body !== preview.body ? { body } : {}),
            });
            toast.success(t('editor.send_queued'));
            onClose();
        } catch (error) {
            if (error instanceof ApiError && error.status === 422) {
                const fields = error.fieldErrors();
                setErrors({ to: Object.entries(fields).find(([path]) => path === 'to' || path.startsWith('to.'))?.[1] ?? '', subject: fields.subject ?? '', body: fields.body ?? '' });
            }
            toast.error(errorMessage(error));
            sending.current = false;
            setPending(false);
        }
    };

    return (
        <Dialog
            open
            wide
            onClose={onClose}
            title={t('editor.send_title')}
            description={preview.reply_to ? t('editor.send_text', { reply_to: preview.reply_to }) : undefined}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button variant="primary" icon={<Send />} pending={pending} onClick={() => void submit()}>
                        {t('editor.send')}
                    </Button>
                </>
            }
        >
            <form
                noValidate
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void submit();
                }}
            >
                <TextInput label={t('editor.send_to')} type="text" inputMode="email" value={to} data-autofocus hint={t('editor.send_to_hint')} error={errors.to || undefined} onChange={(e) => setTo(e.target.value)} />
                <Checkbox checked={bccSelf} onChange={(e) => setBccSelf(e.target.checked)} label={t('editor.send_bcc_self', { reply_to: preview.reply_to ?? '' })} />
                <TextInput label={t('editor.mail_subject')} value={subject} maxLength={255} error={errors.subject || undefined} onChange={(e) => setSubject(e.target.value)} />
                <Textarea label={t('editor.mail_body')} value={body} rows={9} error={errors.body || undefined} onChange={(e) => setBody(e.target.value)} />
                <div className="grid gap-2">
                    <span className="text-sm font-medium text-muted">{t('editor.send_attachments')}</span>
                    <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
                        {preview.attachments.map((file) => (
                            <li key={file.filename} className="inline-flex h-8 items-center gap-1.5 rounded-full bg-surface-2 px-3 text-sm [&_svg]:size-4 [&_svg]:text-muted">
                                <FileText aria-hidden />
                                {file.filename}
                            </li>
                        ))}
                    </ul>
                </div>
            </form>
        </Dialog>
    );
}
