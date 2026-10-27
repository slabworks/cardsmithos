import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import FormField from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { Option } from '@/types';

export type WaiverCard = {
    catalog_card_id: number | null;
    name: string;
    tcg: string;
    collector_number: string | null;
    set_name: string | null;
    notes: string | null;
};

type CatalogHit = {
    id: number;
    name: string;
    tcg: string;
    printedNumber: string | null;
    number: string | null;
    set: string;
    language: string;
    imageUrl: string | null;
};

export function WaiverCardList({ cards }: { cards: WaiverCard[] }) {
    return cards.length ? (
        <ol className="space-y-4">
            {cards.map((card, index) => (
                <li key={index} className="rounded-md border p-4">
                    <p className="font-medium">
                        {index + 1}. {card.name}
                    </p>
                    <p className="text-muted-foreground text-sm">
                        {[
                            card.set_name,
                            card.collector_number,
                            card.tcg.replaceAll('_', ' '),
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    {card.notes ? (
                        <p className="mt-2 text-sm whitespace-pre-wrap">
                            {card.notes}
                        </p>
                    ) : null}
                </li>
            ))}
        </ol>
    ) : (
        <p className="text-muted-foreground text-sm">No cards listed.</p>
    );
}

type Props = {
    searchUrl: string;
    tcgs: Option[];
    catalogGames: string[];
    errors: Record<string, string>;
    disabled: boolean;
    damagePhotos?: boolean;
};

function RosterRow({
    index,
    rowId,
    searchUrl,
    tcgs,
    catalogGames,
    errors,
    onRemove,
    damagePhotos,
}: Omit<Props, 'disabled'> & {
    index: number;
    rowId: number;
    onRemove: () => void;
}) {
    const [card, setCard] = useState<WaiverCard>({
        catalog_card_id: null,
        name: '',
        tcg: 'pokemon',
        collector_number: '',
        set_name: '',
        notes: '',
    });
    const [imageUrl, setImageUrl] = useState<string | null>(null);
    const [results, setResults] = useState<CatalogHit[]>([]);
    const [status, setStatus] = useState('');
    const { post, transform } = useHttp<
        Record<string, never>,
        { cards: CatalogHit[] }
    >({});
    const transformRef = useRef(transform);
    const postRef = useRef(post);
    useEffect(() => {
        postRef.current = post;
        transformRef.current = transform;
    }, [post, transform]);
    const searchable = catalogGames.includes(card.tcg);

    useEffect(() => {
        let active = true;
        setResults([]);
        setStatus('');
        if (!searchable || card.catalog_card_id !== null || !card.name.trim())
            return;
        const timer = window.setTimeout(() => {
            setStatus('Searching…');
            transformRef.current(() => ({
                q: card.name.trim(),
                tcg: card.tcg,
            }));
            void postRef
                .current(searchUrl, {
                    onSuccess: (response) => {
                        if (!active) return;
                        const hits = response.cards;
                        setResults(hits);
                        setStatus(
                            hits.length
                                ? ''
                                : 'No matches. You can enter the card details manually.',
                        );
                    },
                    onError: () => {
                        if (active)
                            setStatus(
                                'Search unavailable. You can enter the card details manually.',
                            );
                    },
                })
                .catch(() => {
                    if (active)
                        setStatus(
                            'Search unavailable. You can enter the card details manually.',
                        );
                });
        }, 250);
        return () => {
            active = false;
            window.clearTimeout(timer);
        };
    }, [card.name, card.tcg, card.catalog_card_id, searchable, searchUrl]);

    const prefix = `cards[${index}]`;
    const id = `roster-${rowId}`;
    return (
        <div className="space-y-4 rounded-md border p-4">
            <div className="flex items-center justify-between gap-3">
                <h3 className="text-sm font-medium">Card {index + 1}</h3>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onRemove}
                    aria-label={`Remove card ${index + 1}`}
                >
                    Remove
                </Button>
            </div>
            <input
                type="hidden"
                name={`${prefix}[catalog_card_id]`}
                value={card.catalog_card_id ?? ''}
            />
            <FormField
                id={`${id}-game`}
                label="Game"
                error={errors[`cards.${index}.tcg`]}
            >
                <NativeSelect
                    id={`${id}-game`}
                    name={`${prefix}[tcg]`}
                    value={card.tcg}
                    onChange={(event) => {
                        setCard({
                            ...card,
                            tcg: event.target.value,
                            catalog_card_id: null,
                            set_name: '',
                            collector_number: '',
                        });
                        setImageUrl(null);
                    }}
                >
                    {tcgs.map((game) => (
                        <option key={game.value} value={game.value}>
                            {game.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            <FormField
                id={`${id}-name`}
                label="Card"
                error={
                    errors[`cards.${index}.name`] ??
                    errors[`cards.${index}.catalog_card_id`]
                }
                hint={
                    searchable
                        ? 'Search by name, number, or set, or enter details manually.'
                        : 'Enter your card details manually.'
                }
            >
                <Input
                    id={`${id}-name`}
                    name={`${prefix}[name]`}
                    required
                    maxLength={255}
                    value={card.name}
                    autoComplete="off"
                    placeholder="Charizard 4/102 Base Set"
                    onChange={(event) => {
                        setCard({
                            ...card,
                            name: event.target.value,
                            catalog_card_id: null,
                            set_name: '',
                            collector_number: '',
                        });
                        setImageUrl(null);
                    }}
                />
            </FormField>
            <p role="status" className="text-muted-foreground text-sm">
                {status}
            </p>
            {results.length ? (
                <ul className="max-h-64 overflow-y-auto rounded-md border">
                    {results.map((hit) => (
                        <li key={hit.id}>
                            <button
                                type="button"
                                className="hover:bg-muted flex w-full items-center gap-3 p-2 text-left"
                                onClick={() => {
                                    setCard({
                                        ...card,
                                        catalog_card_id: hit.id,
                                        name: hit.name,
                                        tcg: hit.tcg,
                                        collector_number:
                                            hit.printedNumber ??
                                            hit.number ??
                                            '',
                                        set_name: hit.set,
                                    });
                                    setImageUrl(hit.imageUrl);
                                    setResults([]);
                                }}
                            >
                                {hit.imageUrl ? (
                                    <img
                                        src={hit.imageUrl}
                                        alt=""
                                        className="h-16 w-12 rounded object-contain"
                                    />
                                ) : null}
                                <span>
                                    <span className="block text-sm font-medium">
                                        {hit.name}
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        {[
                                            hit.set,
                                            hit.printedNumber ?? hit.number,
                                            hit.language,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            ) : null}
            {imageUrl ? (
                <img
                    src={imageUrl}
                    alt={card.name}
                    className="w-24 rounded object-contain"
                />
            ) : null}
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id={`${id}-set`}
                    label="Set"
                    error={errors[`cards.${index}.set_name`]}
                >
                    <Input
                        id={`${id}-set`}
                        name={`${prefix}[set_name]`}
                        maxLength={255}
                        value={card.set_name ?? ''}
                        onChange={(event) =>
                            setCard({
                                ...card,
                                set_name: event.target.value,
                                catalog_card_id: null,
                            })
                        }
                    />
                </FormField>
                <FormField
                    id={`${id}-number`}
                    label="Collector number"
                    error={errors[`cards.${index}.collector_number`]}
                >
                    <Input
                        id={`${id}-number`}
                        name={`${prefix}[collector_number]`}
                        maxLength={255}
                        value={card.collector_number ?? ''}
                        onChange={(event) =>
                            setCard({
                                ...card,
                                collector_number: event.target.value,
                                catalog_card_id: null,
                            })
                        }
                    />
                </FormField>
            </div>
            <FormField
                id={`${id}-notes`}
                label="Condition notes (optional)"
                error={errors[`cards.${index}.notes`]}
            >
                <Textarea
                    id={`${id}-notes`}
                    name={`${prefix}[notes]`}
                    maxLength={2000}
                    rows={3}
                    placeholder="For example: crease near the top edge, whitening on the back corners…"
                    value={card.notes ?? ''}
                    onChange={(event) =>
                        setCard({ ...card, notes: event.target.value })
                    }
                />
            </FormField>
            {damagePhotos ? (
                <FormField
                    id={`${id}-photos`}
                    label="Photos of your card (optional)"
                    hint="Up to 6 JPG, PNG, or WebP images, 5 MB each. Show the damage clearly."
                    error={
                        Object.entries(errors).find(([key]) =>
                            key.startsWith(`cards.${index}.photos`),
                        )?.[1]
                    }
                >
                    <Input
                        id={`${id}-photos`}
                        type="file"
                        name={`${prefix}[photos][]`}
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                    />
                </FormField>
            ) : null}
            {errors[`cards.${index}`] ? (
                <p className="text-destructive text-sm">
                    {errors[`cards.${index}`]}
                </p>
            ) : null}
        </div>
    );
}

export default function WaiverCardRoster(props: Props) {
    const [rows, setRows] = useState<number[]>(props.damagePhotos ? [0] : []);
    const nextId = useRef(props.damagePhotos ? 1 : 0);
    return (
        <fieldset disabled={props.disabled} className="space-y-4">
            <legend className="text-lg font-semibold">
                {props.damagePhotos
                    ? 'Cards to review'
                    : 'Cards you’re sending (optional)'}
            </legend>
            <p className="text-muted-foreground text-sm">
                {props.damagePhotos
                    ? 'Find your cards in the catalog or enter their details manually. Add each copy separately, with notes and photos of its damage.'
                    : 'List the cards in this package and any damage you’d like us to know about. Add each copy separately. Your list is saved when you sign the waiver.'}
            </p>
            {rows.map((rowId, index) => (
                <RosterRow
                    key={rowId}
                    {...props}
                    rowId={rowId}
                    index={index}
                    onRemove={() =>
                        setRows(rows.filter((row) => row !== rowId))
                    }
                />
            ))}
            {props.errors.cards ? (
                <p className="text-destructive text-sm">{props.errors.cards}</p>
            ) : null}
            <Button
                type="button"
                variant="outline"
                disabled={rows.length >= (props.damagePhotos ? 20 : 100)}
                onClick={() => setRows([...rows, nextId.current++])}
            >
                Add a card
            </Button>
        </fieldset>
    );
}
