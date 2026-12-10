import type { TechniqueStep } from '@/types';

export type Technique = {
    name: string;
    category: string;
    description: string;
    fields: string;
    variants?: string[];
    guide?: string;
    polishing?: boolean;
};
export const techniques: Technique[] = [
    {
        name: 'Humidor',
        guide: 'humidor-setup',
        category: 'Hydration',
        description: 'Humidify in a controlled-humidity box',
        fields: 'humid',
    },
    {
        name: 'Hydro Pump',
        guide: 'hydro-pump',
        category: 'Hydration',
        description: 'Indirect hydration between foam pads',
        fields: 'hydro',
    },
    {
        name: 'Bubblebeam',
        guide: 'bubblebeam',
        category: 'Hydration',
        description: 'Light indirect humidify between foam mats',
        fields: 'hydro',
    },
    {
        name: 'Snail Trail',
        guide: 'snail-trail',
        category: 'Hydration',
        description: 'Spot moisture on a small area',
        fields: 'hydro',
    },
    {
        name: 'Fire Blast',
        guide: 'fire-blast',
        category: 'Heat press',
        description: 'Hydrate, then a long low-heat press',
        fields: 'heat',
        variants: ["Kurt's Card Care Spray", 'Hydration Phase Spray'],
    },
    {
        name: 'Fire Punch',
        guide: 'fire-punch',
        category: 'Heat press',
        description: 'Short humidify and low-heat press',
        fields: 'heat',
        variants: ['1.0', '2.0'],
    },
    {
        name: 'Fire Jab',
        guide: 'fire-jab',
        category: 'Heat press',
        description: 'Long, low-temperature press',
        fields: 'heat',
    },
    {
        name: 'Push/Pull',
        guide: 'push-pull',
        category: 'Crease repair',
        description: 'Tool work along a crease ridge',
        fields: 'none',
    },
    {
        name: 'Fissure',
        guide: 'fissure',
        category: 'Crease repair',
        description: 'Vibrating tool to level a crease',
        fields: 'none',
    },
    {
        name: 'Fiery Dance',
        guide: 'fiery-dance',
        category: 'Crease repair',
        description: 'Warm tool to soften a crease',
        fields: 'tooltemp',
    },
    {
        name: 'Fury Swipes',
        guide: 'fury-swipes',
        category: 'Dent removal',
        description: 'Cross-hatch tool work on a dent',
        fields: 'hydro',
    },
    {
        name: 'Humidity and tool method',
        guide: 'humidity-tool-method',
        category: 'Edge and corner',
        description: 'Humidify, then tool work on edges',
        fields: 'humid',
    },
    {
        name: 'Stone Edge',
        guide: 'stone-edge',
        category: 'Edge and corner',
        description: 'Level dented edges while humidified',
        fields: 'humid',
    },
    {
        name: "Dragon's Breath",
        guide: 'dragons-breath',
        category: 'Edge and corner',
        description: 'Spot moisture on a lifted edge',
        fields: 'none',
    },
    {
        name: 'Polishing',
        guide: 'polishing',
        category: 'Surface',
        description: 'Polish to refresh the holo surface',
        fields: 'surface',
        polishing: true,
    },
    {
        name: 'Scratch reduction',
        guide: 'scratch-reduction',
        category: 'Surface',
        description: 'Reduce light scratches on holo',
        fields: 'surface',
        polishing: true,
    },
    {
        name: 'Water damage and lizard skin',
        guide: 'water-damage-lizard-skin',
        category: 'Water damage',
        description: 'Multi-stage treatment for water damage',
        fields: 'heat',
    },
    {
        name: 'Acrylic plates and clamps',
        category: 'Drying and pressing',
        description: 'Flatten and dry under light pressure',
        fields: 'none',
    },
    {
        name: 'Screwdown plate',
        category: 'Drying and pressing',
        description: 'Flatten and dry in a screwdown holder',
        fields: 'none',
    },
    {
        name: 'Book press',
        category: 'Drying and pressing',
        description: 'Light press between book pages',
        fields: 'none',
    },
    {
        name: 'Air dry',
        category: 'Drying and pressing',
        description: 'Dry flat with no pressure',
        fields: 'none',
    },
];
export const fields: Record<string, string[][]> = {
    heat: [
        ['temp', 'Platen', 'temperature'],
        ['hours', 'Hours', 'number'],
        ['cycles', 'Cycles', 'number'],
        ['ver', 'Verified with thermometer', 'check'],
    ],
    tooltemp: [
        ['temp', 'Tool', 'temperature'],
        ['ver', 'Checked with thermometer', 'check'],
    ],
    humid: [
        ['hours', 'Hours', 'number'],
        ['rh', 'Humidor RH%', 'number'],
    ],
    hydro: [['hours', 'Hours', 'number']],
    surface: [
        ['product', 'Product', 'select'],
        ['passes', 'Passes', 'number'],
    ],
    none: [],
};
export const finishes = [
    ['standard', 'Standard holo'],
    ['nonholo', 'Non-holo'],
    ['sv_ex', 'Scarlet & Violet ex (double rare)'],
    ['radiant', 'Radiant Collection'],
    ['textured', 'Textured full art or SIR'],
    ['jp', 'Listed Japanese card (Shining, deck kit)'],
    ['unsure', 'Not sure'],
];
export const polishingCautions = [
    'sv_ex',
    'radiant',
    'textured',
    'jp',
    'unsure',
];
export const products = [
    "Kurt's Card Care Spray",
    'Hydration Phase Spray',
    'Distilled water',
    "Kurt's Card Care Polish",
    "Kurt's Card Care Recovery",
];
export const surfaceProducts = [
    "Kurt's Card Care Polish",
    "Kurt's Card Care Recovery",
    'Other',
];

export function moveTechnique(
    steps: TechniqueStep[],
    index: number,
    offset: -1 | 1,
): TechniqueStep[] {
    const destination = index + offset;
    if (!steps[index] || !steps[destination]) return steps;

    const reordered = [...steps];
    reordered[index] = steps[destination];
    reordered[destination] = steps[index];
    return reordered;
}
