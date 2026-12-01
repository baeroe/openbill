import { describe, expect, it } from 'vitest';
import { needsEInvoiceNotice } from './einvoice-duty';

describe('needsEInvoiceNotice', () => {
    it('warns while an invoice or a cancellation is on basic', () => {
        expect(needsEInvoiceNotice([{ type: 'invoice', profile: 'basic' }, { type: 'cancellation', profile: 'en16931' }])).toBe(true);
        expect(needsEInvoiceNotice([{ type: 'invoice', profile: 'en16931' }, { type: 'cancellation', profile: 'basic' }])).toBe(true);
    });

    it('stays quiet once both write e-invoices, whatever quotes and confirmations use', () => {
        expect(
            needsEInvoiceNotice([
                { type: 'offer', profile: 'basic' },
                { type: 'confirmation', profile: 'basic' },
                { type: 'invoice', profile: 'en16931' },
                { type: 'cancellation', profile: 'en16931' },
            ]),
        ).toBe(false);
    });
});
