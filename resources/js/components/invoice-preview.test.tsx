import { App } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import InvoicesCreate from '@/pages/invoices/create';

type Props = ComponentProps<typeof InvoicesCreate>;

const submission: Props['submission'] = {
    id: 42,
    status: 'complete',
    statusLabel: 'Complete',
    statusColor: 'emerald',
    notes: null,
    customer: null,
    cardsCount: 1,
    waiverSigned: true,
    portalUrl: null,
    createdAt: null,
};

const customer: Props['customer'] = {
    id: 12,
    name: 'Jordan Lee',
    email: null,
    phone: null,
    platformLabel: null,
    handle: null,
    address_line: null,
    address_city: null,
    address_region: null,
    address_postal_code: null,
    address_country: null,
};

function renderInvoice(currency: string, taxRate: number) {
    return renderToStaticMarkup(
        <App
            initialComponent={() => (
                <InvoicesCreate
                    submission={submission}
                    customer={customer}
                    defaults={{
                        invoice_number: 'INV-0001',
                        issued_at: '2026-12-01',
                        items: [
                            {
                                description: 'Surface cleaning',
                                quantity: 2,
                                unit_price: 50,
                            },
                        ],
                        shipping: 20,
                        packaging: 5,
                        handling: 5,
                        tax_rate: taxRate,
                    }}
                    shop={{
                        logoUrl: '/shop-logos/repair-bench',
                        name: 'Repair Bench',
                        currency,
                        contactEmail: null,
                    }}
                />
            )}
            initialPage={{
                component: 'invoices/create',
                props: {
                    errors: {},
                    currentTeam: { slug: 'repair-bench' },
                    csrfToken: 'test-token',
                },
                url: '/repair-bench/submissions/42/invoice',
                version: null,
                flash: {},
                rememberedState: {},
                rescuedProps: [],
            }}
        />,
    );
}

test.each([
    { currency: 'CAD', taxRate: 13, tax: 14.3, total: 144.3 },
    { currency: 'USD', taxRate: 0, tax: 0, total: 130 },
    { currency: 'EUR', taxRate: 20, tax: 22, total: 152 },
])(
    'invoice preview in $currency excludes shipping from $taxRate% tax',
    ({ currency, taxRate, tax, total }) => {
        const html = renderInvoice(currency, taxRate);
        const money = new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency,
        });

        expect(html).toContain(
            `<dt class="text-muted-foreground">Tax (${taxRate}%)</dt><dd>${money.format(tax)}</dd>`,
        );
        expect(html).toContain(`<dt>Total</dt><dd>${money.format(total)}</dd>`);
    },
);

test('the PDF download submits a protected HTML form scoped to the shop and submission', () => {
    const html = renderInvoice('CAD', 13);

    const form = html.match(/<form\b[^>]*>/)?.[0];
    expect(form).toContain('method="post"');
    expect(form).toContain('action="/repair-bench/submissions/42/invoice"');
    expect(html).toContain('type="hidden" name="_token" value="test-token"');
    expect(html).toContain('Download PDF');
    expect(html).toContain('src="/shop-logos/repair-bench"');
});
