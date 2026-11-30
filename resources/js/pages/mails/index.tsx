import { Head, Link, router } from '@inertiajs/react';
import { Download, Mail as MailIcon, RotateCw, SearchX } from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import useSWR from 'swr';
import { keys } from '@/api/keys';
import { retryMail, useMailList, type Mail, type MailFilters, type MailKind, type MailStatus } from '@/api/mails';
import { Badge, Button, buttonClass, Card, controlClass, cx, Drawer, EmptyState, ErrorState, ListSkeleton, Page, PageHeader, SearchInput, SelectControl, Skeleton, type Tone } from '@/components/ui';
import { appLayout } from '@/layouts/app-shell';
import { errorMessage } from '@/lib/api';
import { formatDateTime } from '@/lib/format';
import { useDebounced } from '@/lib/hooks';
import { path, t, tn } from '@/lib/i18n';
import { toast } from '@/lib/toast';

type Props = { filters: MailFilters; mail: string | null; customers: { id: string; name: string }[] };

const STATUSES: MailStatus[] = ['queued', 'sent', 'failed'];
const KINDS: MailKind[] = ['document', 'test'];
const MAIL_TONE: Record<MailStatus, Tone> = { queued: 'warn', sent: 'ok', failed: 'bad' };
const EMPTY: MailFilters = { status: null, kind: null, customer_id: null, q: null, date_from: null, date_to: null };

/** Time · status · recipients/subject · document; on phones recipients/subject and status. */
const GRID = 'grid-cols-[minmax(0,1fr)_auto] md:grid-cols-[8.5rem_7.5rem_minmax(0,1fr)_12rem]';

/** A date field's value for the URL: null when empty, undefined while a year is still being typed. */
const completeDate = (value: string): string | null | undefined =>
    value === '' ? null : /^\d{4}-\d{2}-\d{2}$/.test(value) && Number(value.slice(0, 4)) >= 1900 ? value : undefined;

/** Mail log (/{locale}/mails): every mail openbill sent or tried to send. Filters and the open entry live in the URL. */
export default function Mails({ filters, mail: openId, customers }: Props) {
    const [query, setQuery] = useState(filters.q ?? '');
    const search = useDebounced(query, 300);
    const [dates, setDates] = useState({ from: filters.date_from ?? '', to: filters.date_to ?? '' });
    const typedDates = useDebounced(dates, 400);
    const list = useMailList(filters);
    const filtered = Object.values(filters).some(Boolean);

    // the filters asked for last: the prop stays old until Inertia answers (see pages/documents/index.tsx)
    const requested = useRef<MailFilters>(filters);
    useEffect(() => {
        requested.current = filters;
    }, [filters]);
    const visit = (next: MailFilters, mail: string | null, replace = false) => {
        const params = Object.fromEntries(Object.entries({ ...next, mail }).filter(([, value]) => value));
        router.get(path('/mails'), params, { preserveState: true, preserveScroll: true, replace, only: ['filters', 'mail'] });
    };
    const set = (patch: Partial<MailFilters>, replace = false) => {
        requested.current = { ...requested.current, q: query.trim() || null, ...patch };
        visit(requested.current, null, replace);
    };
    const reset = () => {
        setQuery('');
        setDates({ from: '', to: '' });
        requested.current = EMPTY;
        visit(EMPTY, null);
    };

    useEffect(() => {
        const q = search.trim() || null;
        if (q !== requested.current.q) set({ q }, true);
    }, [search]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        const from = completeDate(typedDates.from);
        const to = completeDate(typedDates.to);
        if (from === undefined || to === undefined) return;
        if (from !== requested.current.date_from || to !== requested.current.date_to) set({ date_from: from, date_to: to }, true);
    }, [typedDates]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <Page>
            <Head title={t('nav.mails')} />
            <PageHeader title={t('nav.mails')} description={t('mails.description')} />

            <div className="flex flex-wrap items-center gap-2">
                <SearchInput className="max-w-[26rem] flex-[1_1_12rem]" value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t('mails.search')} aria-label={t('mails.search')} />
                <SelectControl className="flex-[1_1_9rem] sm:flex-[0_1_10rem]" value={filters.status ?? ''} onChange={(e) => set({ status: (e.target.value || null) as MailStatus | null })} aria-label={t('mails.filter_status')}>
                    <option value="">{t('documents.any_status')}</option>
                    {STATUSES.map((status) => (
                        <option key={status} value={status}>
                            {t(`mail.status.${status}`)}
                        </option>
                    ))}
                </SelectControl>
                <SelectControl className="flex-[1_1_9rem] sm:flex-[0_1_10rem]" value={filters.kind ?? ''} onChange={(e) => set({ kind: (e.target.value || null) as MailKind | null })} aria-label={t('mails.filter_kind')}>
                    <option value="">{t('mails.any_kind')}</option>
                    {KINDS.map((kind) => (
                        <option key={kind} value={kind}>
                            {t(`mails.kind.${kind}`)}
                        </option>
                    ))}
                </SelectControl>
                <SelectControl className="flex-[1_1_10rem] sm:flex-[0_1_13rem]" value={filters.customer_id ?? ''} onChange={(e) => set({ customer_id: e.target.value || null })} aria-label={t('documents.filter_customer')}>
                    <option value="">{t('documents.all_customers')}</option>
                    {customers.map((customer) => (
                        <option key={customer.id} value={customer.id}>
                            {customer.name}
                        </option>
                    ))}
                </SelectControl>
                <input
                    type="date"
                    className={controlClass(false, 'h-control flex-[1_1_9rem] sm:flex-[0_1_10rem]')}
                    value={dates.from}
                    max={dates.to || undefined}
                    onChange={(e) => setDates((current) => ({ ...current, from: e.target.value }))}
                    aria-label={t('documents.filter_date_from')}
                    title={t('documents.filter_date_from')}
                />
                <input
                    type="date"
                    className={controlClass(false, 'h-control flex-[1_1_9rem] sm:flex-[0_1_10rem]')}
                    value={dates.to}
                    min={dates.from || undefined}
                    onChange={(e) => setDates((current) => ({ ...current, to: e.target.value }))}
                    aria-label={t('documents.filter_date_to')}
                    title={t('documents.filter_date_to')}
                />
                {filtered && (
                    <Button variant="ghost" size="sm" onClick={reset}>
                        {t('documents.reset')}
                    </Button>
                )}
            </div>

            <Card tinted flush className="p-2" aria-busy={list.isLoading || list.isLoadingMore}>
                {list.error ? (
                    <ErrorState error={list.error} onRetry={list.retry} />
                ) : list.isLoading ? (
                    <ListSkeleton rows={6} />
                ) : list.items.length === 0 ? (
                    filtered ? (
                        <EmptyState icon={<SearchX />} title={t('mails.none_found')} actions={<Button onClick={reset}>{t('documents.reset')}</Button>}>
                            {t('documents.none_found_text')}
                        </EmptyState>
                    ) : (
                        <EmptyState icon={<MailIcon />} title={t('mails.empty')}>
                            {t('mails.empty_text')}
                        </EmptyState>
                    )
                ) : (
                    <div className="animate-fade-in">
                        <div aria-hidden className={cx('hidden gap-4 px-5 py-2 text-xs font-medium text-muted md:grid', GRID)}>
                            <span>{t('mails.col_time')}</span>
                            <span>{t('mails.col_status')}</span>
                            <span>{t('mails.col_mail')}</span>
                            <span>{t('mails.col_document')}</span>
                        </div>
                        <div className="grid">
                            {list.items.map((mail) => (
                                <MailRow key={mail.id} mail={mail} onOpen={() => visit(requested.current, mail.id)} />
                            ))}
                        </div>
                        {list.hasMore && (
                            <div className="flex justify-center pt-3">
                                <Button size="sm" pending={list.isLoadingMore} onClick={list.loadMore}>
                                    {t('documents.load_more')}
                                </Button>
                            </div>
                        )}
                        <p className="px-5 pt-4 pb-3 text-sm text-muted">{tn('mails.count', list.total)}</p>
                    </div>
                )}
            </Card>
            {openId && <MailDrawer id={openId} onClose={() => visit(requested.current, null, true)} />}
        </Page>
    );
}

Mails.layout = appLayout;

const documentLabel = (mail: Mail) => (mail.document ? `${t(`document_type.${mail.document.type}`)} ${mail.document.number ?? ''}`.trim() : null);

function MailRow({ mail, onOpen }: { mail: Mail; onOpen(): void }) {
    return (
        <div className={cx('grid min-h-14 items-center gap-x-4 gap-y-1 rounded-md px-4 py-3 transition-colors hover:bg-surface-2 md:px-5', GRID)}>
            <span className="num hidden text-sm text-muted md:block">{formatDateTime(mail.created_at)}</span>
            <span className="col-start-2 row-start-1 justify-self-end md:col-auto md:row-auto md:justify-self-start">
                <Badge tone={MAIL_TONE[mail.status]}>{t(`mail.status.${mail.status}`)}</Badge>
            </span>
            {/* the whole entry opens the detail; the document link stays its own target */}
            <button type="button" onClick={onOpen} className="col-start-1 row-start-1 grid min-w-0 cursor-pointer gap-px text-left md:col-auto md:row-auto">
                <span className="truncate font-strong">{mail.to.join(', ')}</span>
                <span className="truncate text-sm text-muted">
                    {mail.kind === 'test' ? `${t('mails.kind.test')} · ` : ''}
                    {mail.subject}
                </span>
                {mail.status === 'failed' && mail.error && <span className="truncate text-xs text-bad">{mail.error}</span>}
                <span className="num text-xs text-muted md:hidden">{formatDateTime(mail.created_at)}</span>
            </button>
            <span className="col-span-2 truncate text-sm md:col-span-1">
                {mail.document ? (
                    <Link href={path(`/documents/${mail.document.id}`)} className="text-accent no-underline hover:underline">
                        {documentLabel(mail)}
                    </Link>
                ) : (
                    <span className="text-muted">–</span>
                )}
            </span>
        </div>
    );
}

function Row({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-xs font-medium text-muted">{label}</dt>
            <dd className="m-0 min-w-0 break-words">{children}</dd>
        </div>
    );
}

/** Detail of one entry: everything the log keeps as proof, the .eml and "Send again". */
function MailDrawer({ id, onClose }: { id: string; onClose(): void }) {
    const { data: mail, error } = useSWR<Mail>(keys.mail(id), { refreshInterval: (latest) => (latest?.status === 'queued' ? 3000 : 0) });
    const [retrying, setRetrying] = useState(false);

    const retry = async (failed: Mail) => {
        setRetrying(true);
        try {
            const next = await retryMail(failed.id, failed.document_id);
            toast.success(t('editor.send_queued'));
            router.get(path('/mails'), { mail: next.id }, { preserveState: true, only: ['filters', 'mail'] });
        } catch (caught) {
            toast.error(errorMessage(caught));
        } finally {
            setRetrying(false);
        }
    };

    return (
        <Drawer
            open
            onClose={onClose}
            title={mail ? mail.subject : t('mails.detail')}
            footer={
                mail && (
                    <>
                        {mail.eml_url && (
                            <a href={keys.mailEml(mail.id)} download className={buttonClass({ variant: 'ghost' })}>
                                <Download aria-hidden />
                                {t('mails.download_eml')}
                            </a>
                        )}
                        {mail.status === 'failed' && mail.kind === 'document' && (
                            <Button variant="primary" icon={<RotateCw />} pending={retrying} onClick={() => void retry(mail)}>
                                {t('editor.mail_retry')}
                            </Button>
                        )}
                    </>
                )
            }
        >
            {error ? (
                <ErrorState error={error} />
            ) : !mail ? (
                <Skeleton h={160} />
            ) : (
                <dl className="m-0 grid gap-4" data-testid="mail-detail">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge tone={MAIL_TONE[mail.status]}>{t(`mail.status.${mail.status}`)}</Badge>
                        <span className="text-sm text-muted">
                            {t(`mails.kind.${mail.kind}`)} · <span className="num">{formatDateTime(mail.sent_at ?? mail.created_at)}</span>
                        </span>
                    </div>
                    {mail.document && (
                        <Row label={t('mails.col_document')}>
                            <Link href={path(`/documents/${mail.document.id}`)} className="text-accent">
                                {documentLabel(mail)}
                            </Link>
                        </Row>
                    )}
                    <Row label={t('mails.from')}>{mail.from_name ? `${mail.from_name} <${mail.from}>` : mail.from}</Row>
                    <Row label={t('mails.to')}>{mail.to.join(', ')}</Row>
                    <Row label={t('mails.reply_to')}>{mail.reply_to}</Row>
                    {mail.bcc.length > 0 && <Row label={t('mails.bcc')}>{mail.bcc.join(', ')}</Row>}
                    <Row label={t('editor.mail_body')}>
                        <pre className="m-0 rounded-md bg-surface-2 p-3 font-sans text-sm whitespace-pre-wrap">{mail.body}</pre>
                    </Row>
                    <Row label={t('mails.attachments')}>
                        {mail.attachments.length === 0 ? (
                            <span className="text-muted">–</span>
                        ) : (
                            <ul className="m-0 grid list-none gap-1.5 p-0">
                                {mail.attachments.map((file) => (
                                    <li key={`${file.filename}-${file.sha256}`} className="grid">
                                        <span className="font-strong">{file.filename}</span>
                                        <span className="font-mono text-xs break-all text-muted">SHA-256 {file.sha256}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Row>
                    <Row label={t('mails.message_id')}>{mail.message_id ? <span className="font-mono text-sm break-all">{mail.message_id}</span> : <span className="text-muted">–</span>}</Row>
                    <Row label={t('mails.server_response')}>{mail.server_response ? <span className="font-mono text-sm">{mail.server_response}</span> : <span className="text-muted">–</span>}</Row>
                    {mail.eml_sha256 && (
                        <Row label={t('mails.eml_sha')}>
                            <span className="font-mono text-xs break-all">{mail.eml_sha256}</span>
                        </Row>
                    )}
                    <Row label={t('mails.attempts')}>
                        {mail.attempts.length === 0 ? (
                            <span className="text-muted">{t('mails.no_attempts')}</span>
                        ) : (
                            <ol className="m-0 grid gap-1.5 pl-5">
                                {mail.attempts.map((attempt, index) => (
                                    <li key={index} className="text-sm">
                                        <span className="num text-muted">{formatDateTime(attempt.at)}</span>
                                        <span className="block break-words text-bad">{attempt.error}</span>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </Row>
                    {mail.retry_of_id && (
                        <Row label={t('mails.retry_of')}>
                            <Link href={path(`/mails?mail=${mail.retry_of_id}`)} preserveState only={['filters', 'mail']} className="text-accent">
                                {t('mails.open_failed')}
                            </Link>
                        </Row>
                    )}
                </dl>
            )}
        </Drawer>
    );
}
