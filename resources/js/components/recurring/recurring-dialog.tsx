import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useCustomerChoices } from '@/api/master-data';
import { createRecurring, type PlanFields } from '@/api/recurring';
import type { DocumentType } from '@/api/types';
import { Button, Dialog, Select } from '@/components/ui';
import { ApiError, errorMessage } from '@/lib/api';
import { todayIso } from '@/lib/format';
import { path, t } from '@/lib/i18n';
import { toast } from '@/lib/toast';
import { PlanFieldsForm } from './plan-fields';

/** Recurring documents are offers, confirmations, invoices or texts; never cancellations. */
const TYPES: DocumentType[] = ['invoice', 'offer', 'confirmation', 'text'];

/** A copy of this document becomes the template. */
export type RecurringSource = { documentId: string; name: string };

/** "New template" (type and customer) or "As recurring template" of a document (`source`); opens the template's editor. Mount it fresh per opening. */
export function RecurringDialog({ open, onClose, source, customerId }: { open: boolean; onClose(): void; source?: RecurringSource; customerId?: string | null }) {
    const [fields, setFields] = useState<PlanFields>({ name: source?.name ?? '', interval_months: 1, timing: 'advance', start_on: todayIso(), end_on: null });
    const [type, setType] = useState<DocumentType>('invoice');
    const [customer, setCustomer] = useState(customerId ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [pending, setPending] = useState(false);
    const customers = useCustomerChoices();

    const submit = async () => {
        setPending(true);
        try {
            const plan = await createRecurring(source ? { ...fields, from_document_id: source.documentId } : { ...fields, type, customer_id: customer || null });
            toast.success(t('recurring.created', { name: plan.name }));
            onClose();
            router.visit(path(`/documents/${plan.template_document_id}`));
        } catch (error) {
            if (error instanceof ApiError && error.violations.length > 0) setErrors(error.fieldErrors());
            else toast.error(errorMessage(error));
        } finally {
            setPending(false);
        }
    };

    return (
        <Dialog
            open={open}
            onClose={onClose}
            wide
            title={source ? t('recurring.from_document_title') : t('recurring.new_title')}
            description={source ? t('recurring.from_document_text') : t('recurring.new_text')}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                    <Button variant="primary" pending={pending} onClick={() => void submit()}>
                        {t('recurring.create')}
                    </Button>
                </>
            }
        >
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    void submit();
                }}
            >
                {!source && (
                    <div className="grid gap-4 xs:grid-cols-2">
                        <Select label={t('recurring.type')} value={type} error={errors.type} onChange={(e) => setType(e.target.value as DocumentType)}>
                            {TYPES.map((value) => (
                                <option key={value} value={value}>
                                    {t(`document_type.${value}`)}
                                </option>
                            ))}
                        </Select>
                        <Select label={t('recurring.customer')} value={customer} error={errors.customer_id} onChange={(e) => setCustomer(e.target.value)}>
                            <option value="">{t('new_document.later')}</option>
                            {(customers.data?.items ?? []).map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </Select>
                    </div>
                )}
                <PlanFieldsForm value={fields} onChange={setFields} errors={errors} />
                <p className="text-sm text-muted">{t('recurring.placeholders_hint')}</p>
                <button type="submit" hidden />
            </form>
        </Dialog>
    );
}
