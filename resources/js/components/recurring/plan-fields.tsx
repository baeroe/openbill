import type { PlanFields } from '@/api/recurring';
import { Select, TextInput } from '@/components/ui';
import { t } from '@/lib/i18n';
import { intervalLabel, intervalOptions } from '@/lib/recurring';

/** Name, interval, timing, start and end of a plan; `locked` keeps the schedule as it is (after the first run). */
export function PlanFieldsForm({ value, onChange, errors, locked = false, disabled = false }: { value: PlanFields; onChange(next: PlanFields): void; errors: Record<string, string>; locked?: boolean; disabled?: boolean }) {
    const set = (patch: Partial<PlanFields>) => onChange({ ...value, ...patch });
    const hint = locked ? t('recurring.schedule_locked') : undefined;

    return (
        <div className="grid gap-4 [grid-template-columns:repeat(auto-fill,minmax(12.5rem,1fr))]">
            <TextInput label={t('recurring.name')} wrapClassName="xs:col-span-2" value={value.name} disabled={disabled} maxLength={200} error={errors.name} onChange={(e) => set({ name: e.target.value })} />
            <Select label={t('recurring.interval')} value={value.interval_months} disabled={disabled || locked} error={errors.interval_months} hint={hint} onChange={(e) => set({ interval_months: Number(e.target.value) })}>
                {intervalOptions(value.interval_months).map((months) => (
                    <option key={months} value={months}>
                        {intervalLabel(months)}
                    </option>
                ))}
            </Select>
            <Select
                label={t('recurring.timing')}
                value={value.timing}
                disabled={disabled || locked}
                error={errors.timing}
                hint={locked ? undefined : t(`recurring.timing_${value.timing}_hint`)}
                onChange={(e) => set({ timing: e.target.value as PlanFields['timing'] })}
            >
                <option value="advance">{t('recurring.timing_advance')}</option>
                <option value="arrears">{t('recurring.timing_arrears')}</option>
            </Select>
            <TextInput label={t('recurring.start_on')} type="date" value={value.start_on} disabled={disabled || locked} error={errors.start_on} onChange={(e) => set({ start_on: e.target.value || value.start_on })} />
            <TextInput label={t('recurring.end_on')} type="date" value={value.end_on ?? ''} disabled={disabled} error={errors.end_on} hint={t('recurring.end_on_hint')} onChange={(e) => set({ end_on: e.target.value || null })} />
        </div>
    );
}
