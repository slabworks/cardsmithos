import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import WaiverCardRoster from './waiver-card-roster';

test('estimate cards show their available artwork when the waiver opens', () => {
    const card = {
        catalog_card_id: 12,
        name: 'Heracross',
        tcg: 'pokemon',
        collector_number: '001/103',
        set_name: 'Delta Reign',
        notes: null,
        imageUrl: '/catalog/pokemon/heracross.jpg',
    };
    const html = renderToStaticMarkup(
        <WaiverCardRoster
            suggestedCards={[
                card,
                {
                    ...card,
                    catalog_card_id: null,
                    name: 'Manual card',
                    imageUrl: null,
                },
            ]}
            searchUrl="/waiver/cards/search"
            tcgs={[{ value: 'pokemon', label: 'Pokémon' }]}
            catalogGames={['pokemon']}
            errors={{}}
            disabled={false}
        />,
    );

    const previews = html.match(/<img\b[^>]*>/g) ?? [];
    expect(previews).toHaveLength(1);
    expect(previews[0]).toContain(`src="${card.imageUrl}"`);
    expect(previews[0]).toContain('alt="Heracross"');
    expect(html).toContain('value="Manual card"');
});
