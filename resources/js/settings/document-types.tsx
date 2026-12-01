import { ListPlus, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { useFieldDefinitions } from '@/api/fields';
import { useTextBlocks } from '@/api/master-data';
import { saveDocumentType, useDocumentTypes, useNumberPreview, type DocumentTypeInput, type DocumentTypeSetting } from '@/api/settings';
import { useTemplates } from '@/api/templates';
import { DOCUMENT_TYPES, type ComplianceProfile, type DocumentType } from '@/api/types';
import { Badge, ButtonLink, CardHead, ErrorState, Notice, Select, Skeleton, Tabs, TextInput, cx } from '@/components/ui';
import { SettingsCard } from './settings-card';
import { AttachmentPicker } from '@/components/attachment-picker';
import { ApiError, errorMessage } from '@/lib/api';
import { useLeaveGuard } from '@/lib/hooks';
import { path, t } from '@/lib/i18n';
import { toast } from '@/lib/toast';
import { eInvoiceDutyUrl, needsEInvoiceNotice } from './einvoice-duty';
import { NumberingCard } from './numbering-card';
import { SaveBar } from './save-bar';

export function DocumentTypeSettings() {
    const [type, setType] = useState<DocumentType>('invoice');
    const settings = useDocumentTypes();
    const current = settings.data?.find((setting) => setting.type === type);

    return (
        <div className="grid gap-6">
            {settings.data && needsEInvoiceNotice(settings.data) && (
                <Notice tone="warn" icon={<TriangleAlert />}>
                    <b>{t('settings.einvoice_duty_title')}</b> {t('settings.einvoice_duty_text')}{' '}
                    <a href={eInvoiceDutyUrl()} target="_blank" rel="noreferrer" className="underline underline-offset-2">
                        {t('settings.einvoice_duty_link')}
                    </a>
                </Notice>
            )}
            <Tabs<DocumentType> label={t('settings.doc_type_label')} value={type} onChange={setType} items={DOCUMENT_TYPES.map((value) => ({ value, label: t(`document_type.${value}`) }))} />
            {settings.error ? (
                <ErrorState error={settings.error} onRetry={() => void settings.mutate()} />
            ) : !current ? (
                <Skeleton h={420} r={18} />
            ) : (
                <DocumentTypeForm key={`${type}:${JSON.stringify(current)}`} saved={current} />
            )}
        </div>
    );
}

const inputOf = (setting: DocumentTypeSetting): DocumentTypeInput => ({
    profile: setting.profile,
    template_id: setting.template_id,
    default_intro_block_id: setting.default_intro_block_id,
    default_closing_block_id: setting.default_closing_block_id,
    mail_subject: setting.mail_subject,
    default_mail_block_id: setting.default_mail_block_id,
    payment_term_days: setting.payment_term_days,
    validity_days: setting.validity_days,
    attachments: setting.attachments ?? null,
    numbering: { pattern: setting.numbering.pattern, reset_yearly: setting.numbering.reset_yearly, next_value: setting.numbering.next_value },
});

function DocumentTypeForm({ saved }: { saved: DocumentTypeSetting }) {
    const type = saved.type;
    const [form, setForm] = useState<DocumentTypeInput>(() => inputOf(saved));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [pending, setPending] = useState(false);
    const templates = useTemplates();
    const blocks = useTextBlocks();
    const documentFields = useFieldDefinitions('document');
    const positionFields = useFieldDefinitions('position');
    const preview = useNumberPreview(type, form.numbering.pattern, form.numbering.reset_yearly, form.numbering.next_value ?? null);
    const dirty = JSON.stringify(form) !== JSON.stringify(inputOf(saved));
    const releaseGuard = useLeaveGuard(dirty, t('settings.leave_confirm'));
    const set = (patch: Partial<DocumentTypeInput>) => setForm((current) => ({ ...current, ...patch }));
    const setNumbering = (patch: Partial<DocumentTypeInput['numbering']>) => setForm((current) => ({ ...current, numbering: { ...current.numbering, ...patch } }));
    const profiles: ComplianceProfile[] = type === 'invoice' || type === 'cancellation' ? ['basic', 'en16931'] : ['basic'];
    const templateOptions = (templates.data ?? []).filter((template) => template.document_types.includes(type) || template.id === form.template_id);
    const blockOptions = (kinds: string[]) => (blocks.data ?? []).filter((block) => kinds.includes(block.kind));
    const isText = type === 'text';
    const fieldsForType = [...(documentFields.data ?? []), ...(isText ? [] : (positionFields.data ?? []))].filter((field) => field.doc_types.includes(type));

    const submit = async () => {
        setPending(true);
        try {
            // send next_value only when it was changed: the counter may have moved since the page loaded
            const numbering = form.numbering.next_value === saved.numbering.next_value ? { pattern: form.numbering.pattern, reset_yearly: form.numbering.reset_yearly } : form.numbering;
            await saveDocumentType(type, { ...form, numbering });
            releaseGuard();
            setErrors({});
            toast.success(t('settings.doc_type_saved', { type: t(`document_type.${type}`) }));
        } catch (error) {
            if (error instanceof ApiError && error.status === 422) setErrors(error.fieldErrors());
            toast.error(errorMessage(error));
        } finally {
            setPending(false);
        }
    };

    const days = (key: 'payment_term_days' | 'validity_days', label: string) => (
        <TextInput
            label={label}
            type="number"
            min={0}
            max={365}
            inputMode="numeric"
            value={form[key] ?? ''}
            error={errors[key]}
            aside={<span className="rounded-full bg-surface-2 px-2 py-px text-xs">{t('settings.days')}</span>}
            onChange={(e) => set({ [key]: e.target.value === '' ? null : Math.max(0, Math.trunc(Number(e.target.value))) } as Partial<DocumentTypeInput>)}
        />
    );

    return (
        <form
            noValidate
            className="grid gap-6"
            onSubmit={(e) => {
                e.preventDefault();
                void submit();
            }}
        >
            {!isText && (
            <SettingsCard aria-labelledby="dt-profile">
                <CardHead titleId="dt-profile" title={t('settings.profile')} description={t('settings.profile_text')} />
                <div role="radiogroup" aria-labelledby="dt-profile" className="grid gap-3 sm:grid-cols-2">
                    {profiles.map((profile) => (
                        <label key={profile} className={cx('relative grid cursor-pointer gap-1 rounded-lg py-4 pr-4 pl-11 transition-colors', form.profile === profile ? 'bg-accent-soft' : 'bg-surface hover:bg-surface-2')}>
                            <input type="radio" name="profile" checked={form.profile === profile} onChange={() => set({ profile })} className="absolute top-[1.15rem] left-4 size-4 accent-[var(--accent)]" />
                            <span className={cx('font-heading', form.profile === profile && 'text-accent')}>{t(`editor.profile.${profile}`)}</span>
                            <span className="text-sm text-muted">{t(`settings.profile.${profile}_text`)}</span>
                        </label>
                    ))}
                </div>
                {profiles.length === 1 && <p className="mt-3 text-xs text-muted">{t('settings.profile_einvoice_only')}</p>}
            </SettingsCard>
            )}

            <NumberingCard
                id="dt-numbering"
                title={t('settings.numbering')}
                description={t('settings.numbering_text')}
                value={form.numbering}
                errors={{ pattern: errors['numbering.pattern'], next_value: errors['numbering.next_value'] }}
                preview={preview.data}
                onChange={setNumbering}
            />

            <SettingsCard aria-labelledby="dt-defaults">
                <CardHead titleId="dt-defaults" title={t('settings.defaults')} description={t('settings.defaults_text')} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Select label={t('settings.template')} value={form.template_id ?? ''} error={errors.template_id} onChange={(e) => set({ template_id: e.target.value || null })}>
                        <option value="">{t('settings.template_default')}</option>
                        {templateOptions.map((template) => (
                            <option key={template.id} value={template.id}>
                                {template.name}
                            </option>
                        ))}
                    </Select>
                    {type === 'invoice' && days('payment_term_days', t('settings.payment_term'))}
                    {type === 'offer' && days('validity_days', t('settings.validity'))}
                    {!isText && (
                    <>
                    <Select label={t('settings.intro_block')} value={form.default_intro_block_id ?? ''} onChange={(e) => set({ default_intro_block_id: e.target.value || null })}>
                        <option value="">{t('settings.none')}</option>
                        {blockOptions(['intro', 'note']).map((block) => (
                            <option key={block.id} value={block.id}>
                                {block.name}
                            </option>
                        ))}
                    </Select>
                    <Select label={t('settings.closing_block')} value={form.default_closing_block_id ?? ''} onChange={(e) => set({ default_closing_block_id: e.target.value || null })}>
                        <option value="">{t('settings.none')}</option>
                        {blockOptions(['closing', 'payment', 'note']).map((block) => (
                            <option key={block.id} value={block.id}>
                                {block.name}
                            </option>
                        ))}
                    </Select>
                    </>
                    )}
                </div>
            </SettingsCard>

            {!isText && (
                <SettingsCard aria-labelledby="dt-mail">
                    <CardHead titleId="dt-mail" title={t('settings.mail_defaults')} description={t('settings.mail_defaults_text')} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextInput
                            label={t('settings.mail_subject')}
                            value={form.mail_subject ?? ''}
                            maxLength={255}
                            placeholder={t('settings.mail_default_text')}
                            error={errors.mail_subject}
                            wrapClassName="sm:col-span-2"
                            onChange={(e) => set({ mail_subject: e.target.value === '' ? null : e.target.value })}
                        />
                        <Select label={t('settings.mail_block')} value={form.default_mail_block_id ?? ''} error={errors.default_mail_block_id} onChange={(e) => set({ default_mail_block_id: e.target.value || null })}>
                            <option value="">{t('settings.mail_default_text')}</option>
                            {blockOptions(['mail']).map((block) => (
                                <option key={block.id} value={block.id}>
                                    {block.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                </SettingsCard>
            )}

            {(type === 'offer' || type === 'confirmation') && (
                <SettingsCard aria-labelledby="dt-attachments">
                    <CardHead titleId="dt-attachments" title={t('attachments.title')} description={t('attachments.settings_text')} />
                    <AttachmentPicker value={form.attachments ?? []} onChange={(attachments) => set({ attachments: attachments.length === 0 ? null : attachments })} />
                    {errors.attachments && <p className="mt-2 text-xs text-bad">{errors.attachments}</p>}
                </SettingsCard>
            )}

            <div className="flex flex-wrap items-center gap-4 rounded-lg bg-surface-2 px-5 py-4">
                <ListPlus aria-hidden className="size-5 shrink-0 text-muted" />
                <div className="grid min-w-0 gap-1">
                    <b className="font-strong">{t('settings.fields_for_type', { type: t(`document_type.${type}`) })}</b>
                    <div className="flex flex-wrap gap-1.5">
                        {fieldsForType.length === 0 && <span className="text-muted">{t('settings.none_yet')}</span>}
                        {fieldsForType.map((field) => (
                            <Badge key={field.id} plain tone={field.scope === 'position' ? 'accent' : 'neutral'}>
                                {field.scope === 'position' ? t('settings.position_field', { label: field.label }) : field.label}
                            </Badge>
                        ))}
                    </div>
                </div>
                <span className="flex-1" />
                <ButtonLink href={path('/fields?scope=document')} size="sm" variant="soft">
                    {t('settings.manage_fields')}
                </ButtonLink>
            </div>

            <SaveBar dirty={dirty} pending={pending} onReset={() => setForm(inputOf(saved))} />
        </form>
    );
}
