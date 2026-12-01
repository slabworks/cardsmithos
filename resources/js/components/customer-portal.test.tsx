import { App } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import PortalShow from '@/pages/portal/show';

type PortalProps = ComponentProps<typeof PortalShow>;

const submission: PortalProps = {
    shop: { name: 'Repair Bench', contactEmail: 'shop@example.test' },
    customer: { name: 'Jordan Lee' },
    submission: {
        id: 42,
        status: 'in_progress',
        statusLabel: 'In progress',
        statusColor: 'blue',
        createdAt: null,
    },
    returns: [],
    cards: [],
};

const card: PortalProps['cards'][number] = {
    id: 1,
    name: 'Heracross',
    tcgLabel: 'Pokémon',
    collector_number: '001/103',
    conditionBeforeLabel: 'Damaged',
    conditionAfterLabel: 'Lightly Played',
    customerUpdate: {
        status: 'completed',
        statusLabel: 'Completed',
        statusColor: 'emerald',
        steps: [],
        discussion: null,
        photos: [],
    },
};

function renderPortal(overrides: Partial<PortalProps> = {}) {
    return renderToStaticMarkup(
        <App
            initialComponent={() => (
                <PortalShow {...submission} {...overrides} />
            )}
            initialPage={{
                component: 'portal/show',
                props: { errors: {} },
                url: '/portal/example',
                version: null,
                flash: {},
                rememberedState: {},
                rescuedProps: [],
            }}
        />,
    );
}

test('a new submission shows the empty state and shop contact', () => {
    const html = renderPortal();

    expect(html).toContain('Hi Jordan');
    expect(html).toContain('No cards yet');
    expect(html).toContain('mailto:shop@example.test');
    expect(html).not.toContain('Return shipping');
});

test('a card shows its condition change, published steps, and customer discussion', () => {
    const html = renderPortal({
        cards: [
            {
                ...card,
                customerUpdate: {
                    ...card.customerUpdate,
                    steps: ['Cleaned the surface'],
                    discussion: 'The crease remains visible.',
                },
            },
        ],
    });

    expect(html).toContain('Heracross');
    expect(html).toContain('Condition: Damaged → Lightly Played');
    expect(html).toContain('Cleaned the surface');
    expect(html).toContain('The crease remains visible.');
    expect(html).not.toContain('No steps have been posted');
});

test('return shipping displays the carrier and tracking when supplied', () => {
    const html = renderPortal({
        returns: [
            {
                id: 1,
                shippedOn: '2026-12-01',
                carrier: 'Canada Post',
                trackingNumber: 'CX123456789CA',
            },
        ],
    });

    expect(html).toContain('Return shipping');
    expect(html).toContain('with Canada Post');
    expect(html).toContain('CX123456789CA');
});

test('completed photos use thumbnails and link to the full image', () => {
    const html = renderPortal({
        cards: [
            {
                ...card,
                customerUpdate: {
                    ...card.customerUpdate,
                    photos: [
                        {
                            id: 3,
                            name: 'Front after repair',
                            url: '/photos/front-full.webp',
                            thumbUrl: '/photos/front-thumbnail.webp',
                            size: 1200,
                            kind: 'completed',
                            kindLabel: 'Completed',
                        },
                    ],
                },
            },
        ],
    });

    expect(html).toContain('Completed photos');
    expect(html).toContain('href="/photos/front-full.webp"');
    expect(html).toContain('src="/photos/front-thumbnail.webp"');
    expect(html).not.toContain('Issues photos');
});
