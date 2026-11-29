import { Link, router } from '@inertiajs/react';
import { AlertTriangle, Pause, Play, Repeat, Sparkles, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { deleteRecurring, generateRecurring, setRecurringPaused, updateRecurring } from '@/api/recurring';
import type { DocumentPageContext } from '@/api/types';
import { PlanFieldsForm } from '@/components/recurring/plan-fields';
import { Badge, Button, Card, CardHead, ConfirmDialog, Notice, StatusBadge, type Tone } from '@/components/ui';
import { ApiError, errorMessage } from '@/lib/api';
import { formatDate } from '@/lib/format';
import { path, t } from '@/lib/i18n';
import { periodLabel, planFields, planPatch, planState, scheduleLocked, type PlanState } from '@/lib/recurring';
import { toast } from '@/lib/toast';

type Recurring = NonNullable<DocumentPageContext['recurring']>;
type Running = 'save' | 'pause' | 'generate' | 'delete';
const STATE_TONE: Record<PlanState, Tone> = { active: 'ok', paused: 'warn', ended: 'neutral' };

/** The plan of a template, in place of finalize: schedule, pause/resume, "generate now", delete. Key it by the plan's updated_at. */
export function RecurringCard({ recurring }: { recurring: Recurring }) {
    const { plan, documents } = recurring;
    const [fields, setFields] = useState(() => planFields(plan));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [pending, setPending] = useState<Running | null>(null);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const state = planState(plan);
    const locked = scheduleLocked(plan);
    const dirty = JSON.stringify(fields) !== JSON.stringify(planFields(plan));

    const run = async (name: Running, job: () => Promise<void>) => {
        setPending(name);
        try {
            await job();
        } catch (error) {
            if (error instanceof ApiError && error.violations.length > 0) setErrors(error.fieldErrors());
            else toast.error(errorMessage(error));
        } finally {
            setPending(null);
        }
    };

    return (
        <Card tinted aria-labelledby="recurring-heading" data-testid="recurring-card">
            <CardHead
                titleId="recurring-heading"
                title={
                    <span className="inline-flex items-center gap-2">
                        <Repeat aria-hidden className="size-4 text-muted" />
                        {t('recurring.card_title')}
                    </span>
                }
                description={t('recurring.card_text')}
                actions={<Badge tone={STATE_TONE[state]}>{t(`recurring.state_${state}`)}</Badge>}
            />
            <div className="grid gap-5">
                {plan.last_error && (
                    <Notice tone="bad" icon={<AlertTriangle />}>
                        {t('recurring.last_error', { message: plan.last_error })}
                    </Notice>
                )}
                <PlanFieldsForm value={fields} onChange={setFields} errors={errors} locked={locked} disabled={pending !== null} />
                {dirty && (
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button variant="ghost" onClick={() => setFields(planFields(plan))}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant="primary"
                            pending={pending === 'save'}
                            onClick={() =>
                                void run('save', async () => {
                                    await updateRecurring(plan.id, planPatch(fields, plan));
                                    setErrors({});
                                    toast.success(t('recurring.saved'));
                                })
                            }
                        >
                            {t('recurring.save')}
                        </Button>
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid content-start gap-2">
                        <h3 className="text-sm font-medium text-muted">{t('recurring.next_runs')}</h3>
                        {plan.next_runs.length === 0 ? (
                            <p className="text-sm text-muted">{t(`recurring.no_next_${state === 'paused' ? 'paused' : 'ended'}`)}</p>
                        ) : (
                            <ul className="grid gap-1 text-sm">
                                {plan.next_runs.map((next) => (
                                    <li key={next.run_on}>
                                        <span className="num font-strong">{formatDate(next.run_on)}</span> <span className="text-muted">· {t('recurring.period', { period: periodLabel(next.period_start, next.period_end) })}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    <div className="grid content-start gap-2">
                        <h3 className="text-sm font-medium text-muted">{t('recurring.generated')}</h3>
                        {documents.length === 0 ? (
                            <p className="text-sm text-muted">{t('recurring.generated_none')}</p>
                        ) : (
                            <ul className="grid gap-1 text-sm">
                                {documents.map((document) => (
                                    <li key={document.id} className="flex items-center gap-2">
                                        <Link href={path(`/documents/${document.id}`)} className="font-medium text-accent no-underline hover:underline">
                                            {document.number ?? (document.period_start ? formatDate(document.period_start) : t('overview.draft_label'))}
                                        </Link>
                                        <StatusBadge status={document.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>

                <p className="text-sm text-muted">{t('recurring.placeholders_hint')}</p>

                <div className="flex flex-wrap gap-2">
                    <Button
                        variant="primary"
                        icon={<Sparkles />}
                        disabled={state !== 'active'}
                        pending={pending === 'generate'}
                        onClick={() =>
                            void run('generate', async () => {
                                const created = await generateRecurring(plan.id);
                                toast.success(t('recurring.generated_toast'), { label: t('recurring.open_draft'), run: () => router.visit(path(`/documents/${created.id}`)) });
                            })
                        }
                    >
                        {t('recurring.generate_now')}
                    </Button>
                    {state !== 'ended' && (
                        <Button
                            icon={plan.paused ? <Play /> : <Pause />}
                            pending={pending === 'pause'}
                            onClick={() =>
                                void run('pause', async () => {
                                    await setRecurringPaused(plan.id, !plan.paused);
                                    toast.success(t(plan.paused ? 'recurring.resumed' : 'recurring.paused'));
                                })
                            }
                        >
                            {t(plan.paused ? 'recurring.resume' : 'recurring.pause')}
                        </Button>
                    )}
                    <Button variant="ghost" icon={<Trash2 />} className="ml-auto" onClick={() => setConfirmDelete(true)}>
                        {t('recurring.delete')}
                    </Button>
                </div>
            </div>
            <ConfirmDialog
                open={confirmDelete}
                onClose={() => setConfirmDelete(false)}
                danger
                icon={<Trash2 />}
                pending={pending === 'delete'}
                title={t('recurring.delete_title', { name: plan.name })}
                description={t('recurring.delete_text')}
                confirmLabel={t('recurring.delete')}
                onConfirm={() =>
                    void run('delete', async () => {
                        await deleteRecurring(plan.id);
                        toast.success(t('recurring.deleted', { name: plan.name }));
                        router.visit(path('/recurring'));
                    })
                }
            />
        </Card>
    );
}

/** A generated document: which plan and period it came from. */
export function RecurringSourceNotice({ source }: { source: NonNullable<DocumentPageContext['recurring_source']> }) {
    const period = periodLabel(source.period_start, source.period_end);
    return (
        <Notice tone="accent" icon={<Repeat />}>
            {source.template_document_id ? (
                <>
                    {t('recurring.source_prefix')}{' '}
                    <Link href={path(`/documents/${source.template_document_id}`)} className="font-medium text-accent">
                        {source.name}
                    </Link>{' '}
                    {t('recurring.source_period', { period })}
                </>
            ) : (
                t('recurring.source_deleted', { name: source.name, period })
            )}
        </Notice>
    );
}
