import { App } from '@inertiajs/react';
import type { ReactElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import CustomerEstimate from '@/pages/portal/estimate';
import type { Estimate } from '@/types/estimate';
import EstimateCardEditor, { type DraftCard } from './card-editor';

function renderPage(component: ReactElement) {
    return renderToStaticMarkup(
        <App
            initialComponent={() => component}
            initialPage={{
                component: 'Estimate',
                props: { errors: {}, currentTeam: { slug: 'repair-shop' } },
                url: '/',
                version: null,
                flash: {},
                rememberedState: {},
                rescuedProps: [],
            }}
        />,
    );
}

const quote: Estimate = {
    id: 1,
    inquiryId: null,
    status: 'sent',
    statusLabel: 'Awaiting response',
    currency: 'CAD',
    taxBasisPoints: 1300,
    customerName: 'Jordan',
    customerEmail: null,
    terms: 'I agree to the quoted fees.',
    publishedAt: '2026-11-01',
    expiresAt: '2026-12-01',
    expired: false,
    respondedAt: null,
    signerName: null,
    customerNote: null,
    customerUrl: null,
    totals: { subtotal: 15000, tax: 1950, total: 16950 },
    approvedTotals: { subtotal: null, tax: null, total: null },
    items: [
        {
            id: 2,
            name: 'Heracross',
            catalogCardId: null,
            imageUrl: null,
            tcg: 'pokemon',
            tcgLabel: 'Pokémon',
            collectorNumber: '001/103',
            setName: 'Delta Reign',
            repairNotes: null,
            feeCents: 15000,
            decision: null,
            inquiryDetails: null,
        },
    ],
};

function renderQuote(
    estimate: Estimate,
    canRespond: boolean,
    waiverSigningUrl: string | null = null,
) {
    return renderPage(
        <CustomerEstimate
            estimate={estimate}
            shop={{ name: 'Repair shop', contactEmail: null }}
            canRespond={canRespond}
            respondUrl="/estimate/quote/respond"
            requestWaiverUrl={null}
            waiverLinkExpired={false}
            waiverSigningUrl={waiverSigningUrl}
        />,
    );
}

test.each([null, 'jordan@example.com'])(
    'confirms the customer email inside the decision form when the address on file is %s',
    (customerEmail) => {
        const html = renderQuote({ ...quote, customerEmail }, true);
        const confirmation =
            html.match(
                /<form\b[^>]*id="estimate-response"[^>]*>[\s\S]*?<\/form>/,
            )?.[0] ?? '';
        const input = confirmation.match(
            /<input\b[^>]*name="customer_email"[^>]*>/,
        )?.[0];
        const submit = confirmation.match(
            /<button\b[^>]*type="submit"[^>]*>/,
        )?.[0];

        expect(input).toContain('type="email"');
        expect(input).toContain('autoComplete="email"');
        if (customerEmail === null) {
            expect(input).toContain('required=""');
            expect(input).not.toContain('readOnly');
        } else {
            expect(input).toContain('readOnly=""');
            expect(input).toContain(`value="${customerEmail}"`);
        }
        expect(submit).toContain('disabled=""');
    },
);

test('an expired estimate still shows its cards and closes the decision form', () => {
    const html = renderQuote({ ...quote, expired: true }, false);

    expect(html).toContain('Heracross');
    expect(html).toContain('This estimate has expired');
    expect(html).not.toContain('id="estimate-response"');
    expect(html).not.toContain('Approve all cards');
});

test('an approved estimate shows the saved decision and the waiver link', () => {
    const html = renderQuote(
        {
            ...quote,
            status: 'responded',
            statusLabel: 'Responded',
            respondedAt: '2026-11-04',
            signerName: 'Jordan',
            items: quote.items.map((item) => ({
                ...item,
                decision: 'approved',
            })),
            approvedTotals: quote.totals,
        },
        false,
        '/waiver/customer-link',
    );

    expect(html).toContain('1 card approved');
    expect(html).toContain('href="/waiver/customer-link"');
    expect(html).not.toContain('id="estimate-response"');
});

test('each estimate card has its own catalog search with native text suggestions disabled', () => {
    const cards: DraftCard[] = ['Cacnea', 'Heracross'].map((title, index) => ({
        key: `draft-${index + 1}`,
        id: null,
        catalog_card_id: null,
        image_url: null,
        card_title: title,
        tcg: 'pokemon',
        collector_number: '',
        set_name: '',
        repair_notes: '',
        fee: '0.00',
    }));
    const html = renderPage(
        <EstimateCardEditor
            cards={cards}
            tcgs={[{ value: 'pokemon', label: 'Pokémon' }]}
            catalogGames={['pokemon']}
            currency="CAD"
            errors={{}}
            disabled={false}
            onChange={vi.fn()}
            onRemove={vi.fn()}
        />,
    );
    const searches = html.match(/<input\b[^>]*type="search"[^>]*>/g) ?? [];

    expect(searches).toHaveLength(cards.length);
    for (const [index, card] of cards.entries()) {
        const input = searches[index];
        expect(input).toContain(`name="items[${index}][card_title]"`);
        expect(input).toContain(`value="${card.card_title}"`);
        expect(input).toContain('autoComplete="off"');
        expect(input).toContain('autoCorrect="off"');
        expect(input).toContain('autoCapitalize="none"');
        expect(input).toContain('spellCheck="false"');
        expect(input).toContain('writingsuggestions="false"');
    }
});
