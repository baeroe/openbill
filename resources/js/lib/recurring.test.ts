import { beforeAll, describe, expect, it } from 'vitest';
import { initI18n } from './i18n';
import { intervalLabel, intervalOptions, planPatch, planState, scheduleLocked } from './recurring';

beforeAll(() =>
    initI18n({
        locale: 'en',
        translations: {
            'recurring.interval_monthly': 'Monthly',
            'recurring.interval_quarterly': 'Quarterly',
            'recurring.interval_yearly': 'Yearly',
            'recurring.interval_months.other': 'Every :count months',
        },
    }),
);

const form = { name: 'Monitoring', interval_months: 3, timing: 'arrears' as const, start_on: '2026-11-01', end_on: '2027-10-31' };

describe('planState', () => {
    it('is ended without a next run, even when paused', () => {
        expect(planState({ paused: true, next_run_on: null })).toBe('ended');
        expect(planState({ paused: true, next_run_on: '2026-12-01' })).toBe('paused');
        expect(planState({ paused: false, next_run_on: '2026-12-01' })).toBe('active');
    });
});

describe('planPatch', () => {
    it('sends the schedule only until the first run', () => {
        expect(planPatch(form, { last_run_at: null })).toEqual(form);
        expect(planPatch(form, { last_run_at: '2026-11-01T00:00:00+00:00' })).toEqual({ name: 'Monitoring', end_on: '2027-10-31' });
        expect(scheduleLocked({ last_run_at: null })).toBe(false);
    });
});

describe('intervals', () => {
    it('names the usual intervals and counts the others', () => {
        expect([1, 3, 12, 2].map(intervalLabel)).toEqual(['Monthly', 'Quarterly', 'Yearly', 'Every 2 months']);
    });

    it('adds a stored interval that the form does not offer', () => {
        expect(intervalOptions(1)).toEqual([1, 2, 3, 6, 12]);
        expect(intervalOptions(24)).toEqual([1, 2, 3, 6, 12, 24]);
        expect(intervalOptions(4)).toEqual([1, 2, 3, 4, 6, 12]);
    });
});
