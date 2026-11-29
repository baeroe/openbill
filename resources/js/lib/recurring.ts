import type { PlanFields, RecurringPlan } from '@/api/recurring';
import { formatDate } from './format';
import { t, tn } from './i18n';

/** Intervals offered in the plan form; another stored value (API, MCP: 1–24) is added to the list. */
export const INTERVALS = [1, 2, 3, 6, 12];

export type PlanState = 'active' | 'paused' | 'ended';

export function planState(plan: Pick<RecurringPlan, 'paused' | 'next_run_on'>): PlanState {
    if (plan.next_run_on === null) return 'ended';
    return plan.paused ? 'paused' : 'active';
}

/** Start, interval and timing are fixed once the plan has generated a draft (409 recurring_schedule_locked). */
export function scheduleLocked(plan: Pick<RecurringPlan, 'last_run_at'>): boolean {
    return plan.last_run_at !== null;
}

export function intervalOptions(current?: number): number[] {
    return current === undefined || INTERVALS.includes(current) ? INTERVALS : [...INTERVALS, current].sort((a, b) => a - b);
}

export function intervalLabel(months: number): string {
    if (months === 1) return t('recurring.interval_monthly');
    if (months === 3) return t('recurring.interval_quarterly');
    if (months === 12) return t('recurring.interval_yearly');
    return tn('recurring.interval_months', months);
}

export function periodLabel(start: string, end: string | null): string {
    return end ? `${formatDate(start)} – ${formatDate(end)}` : formatDate(start);
}

/** PATCH body: name and end any time; the schedule only while it may still change. */
export function planPatch(form: PlanFields, plan: Pick<RecurringPlan, 'last_run_at'>): Partial<PlanFields> {
    const { name, end_on, ...schedule } = form;
    return scheduleLocked(plan) ? { name, end_on } : { name, end_on, ...schedule };
}

export function planFields(plan: RecurringPlan): PlanFields {
    return { name: plan.name, interval_months: plan.interval_months, timing: plan.timing, start_on: plan.start_on, end_on: plan.end_on };
}
