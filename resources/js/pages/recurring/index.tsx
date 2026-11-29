import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Plus, Repeat } from 'lucide-react';
import { useState } from 'react';
import { useRecurringList, type RecurringPlan } from '@/api/recurring';
import { RecurringDialog } from '@/components/recurring/recurring-dialog';
import { Badge, Button, Card, cx, EmptyState, ErrorState, ListSkeleton, Page, PageHeader, SelectControl, type Tone } from '@/components/ui';
import { appLayout } from '@/layouts/app-shell';
import { formatDate } from '@/lib/format';
import { path, t, tn } from '@/lib/i18n';
import { intervalLabel, planState, type PlanState } from '@/lib/recurring';

type Props = { customer_id: string | null; customers: { id: string; name: string }[] };

/** Name/customer · type · interval · next run · generated; on phones name and next run. */
const COLUMNS = 'grid-cols-[minmax(0,1fr)_auto] md:grid-cols-[minmax(0,2.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1.4fr)_minmax(5rem,auto)]';
const STATE_TONE: Record<PlanState, Tone> = { active: 'ok', paused: 'warn', ended: 'neutral' };

/** Plans of recurring documents (/{locale}/recurring): rows from GET /api/recurring-documents, the customer filter in the URL. */
export default function Recurring({ customer_id: customerId, customers }: Props) {
    const list = useRecurringList(customerId);
    const [session, setSession] = useState(0);
    const [dialogOpen, setDialogOpen] = useState(false);
    const openDialog = () => {
        setSession((n) => n + 1);
        setDialogOpen(true);
    };
    const newButton = (
        <Button variant="primary" icon={<Plus />} onClick={openDialog}>
            {t('recurring.new')}
        </Button>
    );
    const filter = (id: string) => router.get(path('/recurring'), id ? { customer_id: id } : {}, { preserveState: true, preserveScroll: true, replace: true, only: ['customer_id'] });

    return (
        <Page>
            <Head title={t('nav.recurring')} />
            <PageHeader title={t('nav.recurring')} description={t('recurring.description')} actions={newButton} />

            <div className="flex flex-wrap items-center gap-3">
                <SelectControl className="w-full max-w-[18rem]" aria-label={t('recurring.filter_customer')} value={customerId ?? ''} onChange={(e) => filter(e.target.value)}>
                    <option value="">{t('recurring.all_customers')}</option>
                    {customers.map((customer) => (
                        <option key={customer.id} value={customer.id}>
                            {customer.name}
                        </option>
                    ))}
                </SelectControl>
                {!list.isLoading && !list.error && <span className="text-sm text-muted">{tn('recurring.count', list.total)}</span>}
            </div>

            <Card flush aria-busy={list.isLoading || list.isLoadingMore}>
                {list.error ? (
                    <ErrorState error={list.error} onRetry={list.retry} />
                ) : list.isLoading ? (
                    <ListSkeleton rows={4} />
                ) : list.items.length === 0 ? (
                    <EmptyState icon={<Repeat />} title={customerId ? t('recurring.none_for_customer') : t('recurring.empty')} actions={newButton}>
                        {t('recurring.empty_text')}
                    </EmptyState>
                ) : (
                    <>
                        <div aria-hidden className={cx('hidden gap-4 px-6 pt-2 text-xs font-medium text-muted md:grid', COLUMNS)}>
                            <span>{t('recurring.col_name')}</span>
                            <span>{t('recurring.col_type')}</span>
                            <span>{t('recurring.col_interval')}</span>
                            <span>{t('recurring.col_next')}</span>
                            <span className="text-right">{t('recurring.col_generated')}</span>
                        </div>
                        <div className="grid animate-fade-in gap-0.5 p-2">
                            {list.items.map((plan) => (
                                <PlanRow key={plan.id} plan={plan} />
                            ))}
                        </div>
                        {list.hasMore && (
                            <div className="flex justify-center pb-4">
                                <Button size="sm" pending={list.isLoadingMore} onClick={list.loadMore}>
                                    {t('documents.load_more')}
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </Card>
            <RecurringDialog key={session} open={dialogOpen} onClose={() => setDialogOpen(false)} customerId={customerId} />
        </Page>
    );
}

Recurring.layout = appLayout;

function PlanRow({ plan }: { plan: RecurringPlan }) {
    const state = planState(plan);
    return (
        <Link href={path(`/documents/${plan.template_document_id}`)} className={cx('grid items-center gap-4 rounded-md px-4 py-3 text-inherit no-underline transition-colors hover:bg-surface-2', COLUMNS)}>
            <span className="grid min-w-0 gap-0.5">
                <strong className="truncate font-semibold">{plan.name}</strong>
                <span className="truncate text-sm text-muted">{plan.customer?.name ?? t('documents.no_customer')}</span>
                {plan.last_error && (
                    <span className="flex min-w-0 items-center gap-1 text-xs text-bad" title={plan.last_error}>
                        <AlertTriangle aria-hidden className="size-3.5 shrink-0" />
                        <span className="truncate">{t('recurring.last_error', { message: plan.last_error })}</span>
                    </span>
                )}
            </span>
            <span className="hidden truncate md:block">{plan.type ? t(`document_type.${plan.type}`) : '–'}</span>
            <span className="hidden truncate md:block">
                {intervalLabel(plan.interval_months)}
                <span className="block text-sm text-muted">{t(`recurring.timing_${plan.timing}`)}</span>
            </span>
            <span className="grid justify-items-end gap-1 md:justify-items-start">
                {state === 'active' ? <span className="num">{formatDate(plan.next_run_on)}</span> : null}
                <Badge tone={STATE_TONE[state]}>{t(`recurring.state_${state}`)}</Badge>
            </span>
            <span className="num hidden text-right md:block">{plan.generated_count}</span>
        </Link>
    );
}
