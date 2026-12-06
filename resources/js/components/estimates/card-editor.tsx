import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import FormField from '@/components/form-field';
import InquiryDetails from '@/components/estimates/inquiry-details';
import type { EstimateInquiryDetails } from '@/types/estimate';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { index as searchCatalogCards } from '@/routes/catalog/cards';
import type { Option } from '@/types';

export type DraftCard = {
    key: string;
    id: number | null;
    catalog_card_id: number | null;
    image_url: string | null;
    card_title: string;
    tcg: string;
    collector_number: string;
    set_name: string;
    repair_notes: string;
    fee: string;
};

type CatalogHit = {
    id: number;
    name: string;
    number: string | null;
    printedNumber: string | null;
    language: string;
    set: string;
    imageUrl: string | null;
    tcg: string;
};

type Props = {
    cards: DraftCard[];
    inquiryDetails?: Record<number, EstimateInquiryDetails | null>;
    tcgs: Option[];
    catalogGames: string[];
    currency: string;
    errors: Record<string, string>;
    disabled: boolean;
    onChange: (cards: DraftCard[]) => void;
    onRemove: (key: string) => void;
};

const cardTextInputProps = {
    autoComplete: 'off',
    autoCorrect: 'off',
    autoCapitalize: 'none',
    spellCheck: false,
    writingsuggestions: 'false',
} as const;

function isCatalogHit(value: unknown): value is CatalogHit {
    if (value === null || typeof value !== 'object') {
        return false;
    }

    return (
        'id' in value &&
        typeof value.id === 'number' &&
        'name' in value &&
        typeof value.name === 'string' &&
        'set' in value &&
        typeof value.set === 'string' &&
        'tcg' in value &&
        typeof value.tcg === 'string' &&
        'imageUrl' in value &&
        (value.imageUrl === null || typeof value.imageUrl === 'string')
    );
}

function blankCard(key: string): DraftCard {
    return {
        key,
        id: null,
        catalog_card_id: null,
        image_url: null,
        card_title: '',
        tcg: 'pokemon',
        collector_number: '',
        set_name: '',
        repair_notes: '',
        fee: '0.00',
    };
}

export default function EstimateCardEditor({
    cards,
    inquiryDetails,
    tcgs,
    catalogGames,
    currency,
    errors,
    disabled,
    onChange,
    onRemove,
}: Props) {
    const nextDraftCard = useRef(0);

    const addCard = () => {
        nextDraftCard.current += 1;
        onChange([...cards, blankCard(`draft-${nextDraftCard.current}`)]);
    };

    const update = (key: string, patch: Partial<DraftCard>) => {
        onChange(
            cards.map((card) =>
                card.key === key ? { ...card, ...patch } : card,
            ),
        );
    };

    return (
        <div className="space-y-4">
            {cards.map((card, index) => (
                <EstimateCardRow
                    key={card.key}
                    card={card}
                    inquiryDetails={
                        card.id ? (inquiryDetails?.[card.id] ?? null) : null
                    }
                    index={index}
                    tcgs={tcgs}
                    catalogGames={catalogGames}
                    currency={currency}
                    errors={errors}
                    disabled={disabled}
                    onChange={(patch) => update(card.key, patch)}
                    onRemove={() => onRemove(card.key)}
                />
            ))}
            <Button
                type="button"
                variant="outline"
                disabled={disabled}
                onClick={addCard}
            >
                Add card
            </Button>
        </div>
    );
}

function EstimateCardRow({
    card,
    inquiryDetails,
    index,
    tcgs,
    catalogGames,
    currency,
    errors,
    disabled,
    onChange,
    onRemove,
}: {
    card: DraftCard;
    inquiryDetails: EstimateInquiryDetails | null;
    index: number;
    tcgs: Option[];
    catalogGames: string[];
    currency: string;
    errors: Record<string, string>;
    disabled: boolean;
    onChange: (patch: Partial<DraftCard>) => void;
    onRemove: () => void;
}) {
    const slug = useCurrentTeamSlug();
    const { get } = useHttp();
    const getRef = useRef(get);
    const requestId = useRef(0);
    const [results, setResults] = useState<CatalogHit[]>([]);
    const searchable = catalogGames.includes(card.tcg);
    const id = `estimate-item-${card.key}`;

    useEffect(() => {
        getRef.current = get;
    }, [get]);

    useEffect(() => {
        if (
            !searchable ||
            card.catalog_card_id !== null ||
            card.card_title.trim() === ''
        ) {
            setResults([]);

            return;
        }

        const query = card.card_title.trim();
        const current = ++requestId.current;
        const handle = window.setTimeout(() => {
            void getRef.current(
                searchCatalogCards.url(slug, {
                    query: { q: query, tcg: card.tcg },
                }),
                {
                    onSuccess: (response) => {
                        if (current !== requestId.current) {
                            return;
                        }

                        const hits =
                            response !== null &&
                            typeof response === 'object' &&
                            'cards' in response &&
                            Array.isArray(response.cards)
                                ? response.cards.filter(isCatalogHit)
                                : [];
                        setResults(hits);
                    },
                },
            );
        }, 250);

        return () => window.clearTimeout(handle);
    }, [card.card_title, card.tcg, card.catalog_card_id, searchable, slug]);

    return (
        <fieldset
            disabled={disabled}
            className="space-y-4 rounded-xl border p-5"
        >
            <div className="flex items-center justify-between gap-3">
                <legend className="font-semibold">Card {index + 1}</legend>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onRemove}
                >
                    Remove
                </Button>
            </div>
            <InquiryDetails details={inquiryDetails} />
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
                {card.image_url ? (
                    <img
                        src={card.image_url}
                        alt={card.card_title}
                        className="mx-auto w-40 shrink-0 rounded border object-contain sm:mx-0"
                    />
                ) : null}
                <div className="grid min-w-0 flex-1 gap-4 sm:grid-cols-2">
                    <FormField
                        id={`${id}-catalog-query`}
                        label="Card"
                        error={errors[`items.${index}.card_title`]}
                        className="relative sm:col-span-2"
                        hint={
                            searchable
                                ? 'Search by name, number, or set. Change the game to search a different catalog.'
                                : undefined
                        }
                    >
                        <Input
                            {...cardTextInputProps}
                            id={`${id}-catalog-query`}
                            name={`items[${index}][card_title]`}
                            type="search"
                            value={card.card_title}
                            required
                            maxLength={255}
                            onChange={(event) =>
                                onChange({
                                    card_title: event.target.value,
                                    catalog_card_id: null,
                                    image_url: null,
                                })
                            }
                        />
                        {searchable &&
                        card.catalog_card_id === null &&
                        results.length > 0 ? (
                            <ul className="bg-popover absolute top-full z-10 mt-1 max-h-60 w-full overflow-auto rounded-md border shadow-md">
                                {results.map((hit) => (
                                    <li key={hit.id}>
                                        <button
                                            type="button"
                                            className="hover:bg-accent flex w-full items-center gap-3 px-2 py-2 text-left text-sm"
                                            onClick={() =>
                                                onChange({
                                                    catalog_card_id: hit.id,
                                                    image_url: hit.imageUrl,
                                                    card_title: hit.name,
                                                    tcg: hit.tcg,
                                                    collector_number:
                                                        hit.printedNumber ??
                                                        hit.number ??
                                                        '',
                                                    set_name: hit.set,
                                                })
                                            }
                                        >
                                            {hit.imageUrl ? (
                                                <img
                                                    src={hit.imageUrl}
                                                    alt=""
                                                    className="h-16 w-12 shrink-0 rounded object-contain"
                                                />
                                            ) : (
                                                <span className="bg-muted h-16 w-12 shrink-0 rounded" />
                                            )}
                                            <span className="min-w-0">
                                                <span className="block font-medium">
                                                    {hit.name}
                                                </span>
                                                <span className="text-muted-foreground block">
                                                    {[
                                                        hit.set,
                                                        hit.printedNumber ??
                                                            hit.number,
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
                    </FormField>
                    <FormField
                        id={`${id}-game`}
                        label="Game"
                        error={errors[`items.${index}.tcg`]}
                    >
                        <NativeSelect
                            id={`${id}-game`}
                            autoComplete="off"
                            value={card.tcg}
                            onChange={(event) =>
                                onChange({
                                    tcg: event.target.value,
                                    catalog_card_id: null,
                                    image_url: null,
                                })
                            }
                        >
                            {tcgs.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <FormField
                        id={`${id}-collector-code`}
                        label="Collector number"
                        error={errors[`items.${index}.collector_number`]}
                    >
                        <Input
                            {...cardTextInputProps}
                            id={`${id}-collector-code`}
                            value={card.collector_number}
                            maxLength={255}
                            onChange={(event) =>
                                onChange({
                                    collector_number: event.target.value,
                                })
                            }
                        />
                    </FormField>
                    <FormField
                        id={`${id}-set`}
                        label="Set"
                        error={errors[`items.${index}.set_name`]}
                    >
                        <Input
                            {...cardTextInputProps}
                            id={`${id}-set`}
                            value={card.set_name}
                            maxLength={255}
                            onChange={(event) =>
                                onChange({ set_name: event.target.value })
                            }
                        />
                    </FormField>
                    <FormField
                        id={`${id}-fee`}
                        label={`Fixed fee (${currency})`}
                        error={errors[`items.${index}.fee`]}
                    >
                        <Input
                            id={`${id}-fee`}
                            type="number"
                            autoComplete="off"
                            min={0}
                            step="0.01"
                            required
                            value={card.fee}
                            onChange={(event) =>
                                onChange({ fee: event.target.value })
                            }
                        />
                    </FormField>
                    <FormField
                        id={`${id}-repair-notes`}
                        label="Repair notes"
                        hint="Describe the work needed. The client will see this on the estimate."
                        error={errors[`items.${index}.repair_notes`]}
                        className="sm:col-span-2"
                    >
                        <Textarea
                            id={`${id}-repair-notes`}
                            value={card.repair_notes}
                            maxLength={5000}
                            onChange={(event) =>
                                onChange({ repair_notes: event.target.value })
                            }
                        />
                    </FormField>
                </div>
            </div>
        </fieldset>
    );
}
