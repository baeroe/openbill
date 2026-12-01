import type { DocumentTypeSetting } from '@/api/settings';
import { getLocale } from '@/lib/i18n';

/** The settings warn about the e-invoice obligation while an invoice or cancellation still writes plain PDFs. */
export const needsEInvoiceNotice = (settings: Pick<DocumentTypeSetting, 'type' | 'profile'>[]): boolean =>
    settings.some((setting) => (setting.type === 'invoice' || setting.type === 'cancellation') && setting.profile === 'basic');

export const eInvoiceDutyUrl = (): string => `https://openbill.dev/${getLocale() === 'de' ? 'de' : 'en'}/e-invoice#mandatory`;
