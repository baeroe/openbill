import { Link } from '@inertiajs/react';
import { Download, MailWarning, RotateCw, ScrollText, Send } from 'lucide-react';
import { useState } from 'react';
import useSWR from 'swr';
import { keys } from '@/api/keys';
import { retryMail, type MailShort, type MailStatus } from '@/api/mails';
import type { DocumentDetail } from '@/api/types';
import { Badge, Button, buttonClass, Notice, type Tone } from '@/components/ui';
import { errorMessage } from '@/lib/api';
import { formatDateTime } from '@/lib/format';
import { path, t } from '@/lib/i18n';
import { toast } from '@/lib/toast';
import { useMailPreview } from './mail-section';
import { SendDialog } from './send-dialog';

/** Why sending is impossible until someone changes the settings (other reasons show in the dialog). */
const BLOCKING = ['mail_not_configured', 'mail_reply_to_missing'];

const TONE: Record<MailStatus, Tone> = { queued: 'warn', sent: 'ok', failed: 'bad' };

/** Types that can be mailed once finalized. */
export const isSendable = (document: DocumentDetail) => document.type !== 'text' && !document.is_template && document.finalized_at !== null;

/** "Send" in the editor head of a finalized document: opens the dialog with the rendered mail. */
export function SendButton({ document }: { document: DocumentDetail }) {
    const preview = useMailPreview(document);
    const [session, setSession] = useState(0);
    const blocked = !preview.data || BLOCKING.includes(preview.data.reason ?? '');

    return (
        <>
            <Button variant="primary" icon={<Send />} disabled={blocked} onClick={() => setSession((n) => n + 1)}>
                {t('editor.send')}
            </Button>
            {session > 0 && preview.data && <SendDialog key={session} documentId={document.id} preview={preview.data} onClose={() => setSession(0)} />}
        </>
    );
}

/** The newest mail that went out, for "Sent on … to …" in the head. */
export const lastSent = (document: DocumentDetail): MailShort | undefined => document.mails?.find((mail) => mail.status === 'sent');

/** Card "Sending": the mails of this document, newest first; asks again while one waits in the queue. */
export function MailsCard({ document }: { document: DocumentDetail }) {
    // same key as the page: the answer also updates the head ("Sent on …") and last_sent_at
    const { data } = useSWR<DocumentDetail>(keys.document(document.id), { refreshInterval: (latest) => (latest?.mails?.some((mail) => mail.status === 'queued') ? 3000 : 0) });
    const mails = (data ?? document).mails ?? [];
    const preview = useMailPreview(document);
    const reason = preview.data?.reason ?? null;
    const [retrying, setRetrying] = useState<string | null>(null);

    const retry = async (mail: MailShort) => {
        setRetrying(mail.id);
        try {
            await retryMail(mail.id, document.id);
            toast.success(t('editor.send_queued'));
        } catch (error) {
            toast.error(errorMessage(error));
        } finally {
            setRetrying(null);
        }
    };

    return (
        <section className="grid min-w-0 gap-3" aria-labelledby="mails-heading" data-testid="mails-card">
            <div>
                <h2 id="mails-heading" className="text-lg font-heading">
                    {t('editor.mails')}
                </h2>
                <p className="mt-0.5 text-sm text-muted">{t('editor.mails_text')}</p>
            </div>
            {reason && BLOCKING.includes(reason) && (
                <Notice tone="warn" icon={<MailWarning />}>
                    {t(`errors.${reason}`)}{' '}
                    <Link href={path('/settings/organization')} className="font-strong underline">
                        {t('editor.mail_settings')}
                    </Link>
                </Notice>
            )}
            {mails.length === 0 ? (
                <p className="text-sm text-muted">{t('editor.mails_none')}</p>
            ) : (
                <ul className="m-0 grid list-none gap-2 p-0">
                    {mails.map((mail) => (
                        <li key={mail.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg bg-surface-2 px-4 py-3">
                            <Badge tone={TONE[mail.status]}>{t(`mail.status.${mail.status}`)}</Badge>
                            <span className="grid min-w-0 flex-[1_1_14rem]">
                                <span className="font-strong break-words">{mail.to.join(', ')}</span>
                                <span className="text-xs text-muted num">{`${formatDateTime(mail.sent_at ?? mail.created_at)} · ${mail.subject}`}</span>
                                {mail.error && <span className="text-xs break-words text-bad">{mail.error}</span>}
                            </span>
                            {mail.status === 'failed' && (
                                <Button size="sm" icon={<RotateCw />} pending={retrying === mail.id} onClick={() => void retry(mail)}>
                                    {t('editor.mail_retry')}
                                </Button>
                            )}
                            {mail.status === 'sent' && (
                                <a href={keys.mailEml(mail.id)} download className={buttonClass({ size: 'sm', variant: 'ghost' })}>
                                    <Download aria-hidden />
                                    .eml
                                </a>
                            )}
                            <Link href={path(`/mails?mail=${mail.id}`)} className={buttonClass({ size: 'sm', variant: 'ghost' })}>
                                <ScrollText aria-hidden />
                                {t('editor.mail_log')}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
