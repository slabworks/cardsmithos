import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatMoney } from '@/lib/format';
import { index as searchCatalogCards } from '@/routes/catalog/cards';
import type { Card, Option } from '@/types';

type CatalogHit = {
    id: number;
    name: string;
    number: string | null;
    printedNumber: string | null;
    language: string;
    set: string;
    releasedOn: string | null;
    imageUrl: string | null;
    tcg: string;
};

type Props = {
    card?: Card;
    errors: Record<string, string>;
    tcgs: Option[];
    catalogGames: string[];
    cardStatuses: Option[];
    cardConditions: Option[];
    rateTypes: Option[];
    waiverSigned: boolean;
    shop: {
        currency: string;
        hourlyRate: string | null;
        defaultFixedRate: string | null;
    };
};

function minutesFromSeconds(seconds: number | null | undefined): string {
    return seconds ? String(Math.round(seconds / 60)) : '';
}

function initialGame(card: Card | undefined, tcgs: Option[]): string {
    if (card?.tcg) {
        return card.tcg;
    }

    return (
        tcgs.find((option) => option.value === 'pokemon')?.value ??
        tcgs[0]?.value ??
        ''
    );
}

function isCatalogHit(value: unknown): value is CatalogHit {
    if (value === null || typeof value !== 'object') {
        return false;
    }

    return (
        'id' in value &&
        typeof value.id === 'number' &&
        'name' in value &&
        typeof value.name === 'string' &&
        'tcg' in value &&
        typeof value.tcg === 'string' &&
        'set' in value &&
        typeof value.set === 'string' &&
        'language' in value &&
        typeof value.language === 'string'
    );
}

function collectorNumber(hit: CatalogHit): string {
    return hit.printedNumber ?? hit.number ?? '';
}

function resultMeta(hit: CatalogHit): string {
    const year = hit.releasedOn?.slice(0, 4);

    return [hit.set, hit.printedNumber ?? hit.number, hit.language, year]
        .filter(Boolean)
        .join(' · ');
}

export default function CardFormFields({
    card,
    errors,
    tcgs,
    catalogGames,
    cardStatuses,
    cardConditions,
    rateTypes,
    waiverSigned,
    shop,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { get, processing } = useHttp({});
    const getRef = useRef(get);
    const requestId = useRef(0);

    const [name, setName] = useState(card?.name ?? '');
    const [tcg, setTcg] = useState(initialGame(card, tcgs));
    const [collectorNumberValue, setCollectorNumberValue] = useState(
        card?.collector_number ?? '',
    );
    const [catalogCardId, setCatalogCardId] = useState<number | null>(
        card?.catalog_card_id ?? null,
    );
    const [catalogImageUrl, setCatalogImageUrl] = useState<string | null>(
        card?.catalog_card_id ? (card.imageUrl ?? null) : null,
    );
    const [results, setResults] = useState<CatalogHit[]>([]);
    const [searched, setSearched] = useState(false);
    const [rateType, setRateType] = useState(card?.rate_type ?? 'flat');
    const [minutes, setMinutes] = useState(
        minutesFromSeconds(card?.restoration_time),
    );
    const [manualFee, setManualFee] = useState(
        card &&
            (card.fee_is_manual ||
                (shop.hourlyRate === null && shop.defaultFixedRate === null))
            ? (card.estimated_fee ?? '')
            : '',
    );

    const searchable = catalogGames.includes(tcg);
    const gameLabel = tcgs.find((option) => option.value === tcg)?.label;

    useEffect(() => {
        getRef.current = get;
    }, [get]);

    useEffect(() => {
        if (!searchable || catalogCardId !== null || name.trim() === '') {
            setResults([]);
            setSearched(false);

            return;
        }

        const query = name.trim();
        const current = ++requestId.current;
        const handle = window.setTimeout(() => {
            void getRef.current(
                searchCatalogCards.url(slug, {
                    query: { q: query, tcg },
                }),
                {
                    onSuccess: (response) => {
                        if (current !== requestId.current) {
                            return;
                        }

                        const cards =
                            response !== null &&
                            typeof response === 'object' &&
                            'cards' in response &&
                            Array.isArray(response.cards)
                                ? response.cards.filter(isCatalogHit)
                                : [];

                        setResults(cards);
                        setSearched(true);
                    },
                },
            );
        }, 250);

        return () => window.clearTimeout(handle);
    }, [name, tcg, searchable, catalogCardId, slug]);

    const computedFee =
        rateType === 'hourly'
            ? shop.hourlyRate !== null && minutes !== ''
                ? (Number(minutes) / 60) * Number(shop.hourlyRate)
                : null
            : shop.defaultFixedRate === null
              ? null
              : Number(shop.defaultFixedRate);
    const defaultFee = card?.quotedFee ?? computedFee;

    return (
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
            {catalogImageUrl ? (
                <img
                    src={catalogImageUrl}
                    alt={name}
                    className="mx-auto w-40 shrink-0 rounded border object-contain sm:mx-0"
                />
            ) : null}
            <div className="grid min-w-0 flex-1 gap-4 sm:grid-cols-2">
                <FormField
                    id="card-name"
                    label="Card"
                    error={errors.name}
                    hint={
                        searchable
                            ? `Search ${gameLabel} by name, number, or set. To search another game, change the Game selection below.`
                            : undefined
                    }
                    className="sm:col-span-2"
                >
                    <Input
                        id="card-name"
                        name="name"
                        required
                        autoFocus={!card}
                        value={name}
                        onChange={(event) => {
                            setName(event.target.value);
                            setCatalogCardId(null);
                            setCatalogImageUrl(null);
                            setSearched(false);
                        }}
                        placeholder="Charizard 4/102 Base Set"
                        autoComplete="off"
                    />
                    <input
                        type="hidden"
                        name="catalog_card_id"
                        value={catalogCardId ?? ''}
                    />
                    {searchable &&
                    catalogCardId === null &&
                    (results.length > 0 ||
                        (searched && !processing && name.trim() !== '')) ? (
                        <div className="overflow-hidden rounded-md border">
                            {results.length > 0 ? (
                                <ul>
                                    {results.map((hit) => (
                                        <li key={hit.id}>
                                            <button
                                                type="button"
                                                className="hover:bg-muted flex w-full items-center gap-3 px-2 py-2 text-left"
                                                onClick={() => {
                                                    setName(hit.name);
                                                    setTcg(hit.tcg);
                                                    setCollectorNumberValue(
                                                        collectorNumber(hit),
                                                    );
                                                    setCatalogCardId(hit.id);
                                                    setCatalogImageUrl(
                                                        hit.imageUrl,
                                                    );
                                                    setResults([]);
                                                    setSearched(false);
                                                }}
                                            >
                                                {hit.imageUrl ? (
                                                    <img
                                                        src={hit.imageUrl}
                                                        alt=""
                                                        className="h-12 w-9 rounded object-cover"
                                                    />
                                                ) : (
                                                    <span className="bg-muted h-12 w-9 rounded" />
                                                )}
                                                <span className="min-w-0">
                                                    <span className="block truncate text-sm font-medium">
                                                        {hit.name}
                                                    </span>
                                                    <span className="text-muted-foreground block truncate text-xs">
                                                        {resultMeta(hit)}
                                                    </span>
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            ) : searched && !processing ? (
                                <p className="text-muted-foreground px-3 py-2 text-xs">
                                    No catalog cards match. You can still add
                                    this name.
                                </p>
                            ) : null}
                        </div>
                    ) : null}
                </FormField>

                <FormField id="card-tcg" label="Game" error={errors.tcg}>
                    <NativeSelect
                        id="card-tcg"
                        name="tcg"
                        required
                        value={tcg}
                        onChange={(event) => {
                            setTcg(event.target.value);
                            setCatalogCardId(null);
                            setCatalogImageUrl(null);
                            setSearched(false);
                        }}
                    >
                        {tcgs.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>

                <FormField
                    id="card-collector-number"
                    label="Collector number"
                    error={errors.collector_number}
                >
                    <Input
                        id="card-collector-number"
                        name="collector_number"
                        value={collectorNumberValue}
                        onChange={(event) =>
                            setCollectorNumberValue(event.target.value)
                        }
                        placeholder="4/102"
                        autoComplete="off"
                    />
                </FormField>

                <FormField
                    id="card-status"
                    label="Status"
                    error={errors.status}
                    hint={
                        waiverSigned
                            ? undefined
                            : 'Only "Pending" is allowed until the waiver is signed.'
                    }
                >
                    <NativeSelect
                        key={card?.status}
                        id="card-status"
                        name="status"
                        defaultValue={card?.status ?? 'pending'}
                    >
                        {cardStatuses.map((option) => (
                            <option
                                key={option.value}
                                value={option.value}
                                disabled={
                                    !waiverSigned && option.value !== 'pending'
                                }
                            >
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>

                <FormField
                    id="card-condition-before"
                    label="Condition before"
                    error={errors.condition_before}
                >
                    <NativeSelect
                        id="card-condition-before"
                        name="condition_before"
                        defaultValue={card?.condition_before ?? ''}
                    >
                        <option value="">—</option>
                        {cardConditions.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>

                <FormField
                    id="card-condition-after"
                    label="Condition after"
                    error={errors.condition_after}
                >
                    <NativeSelect
                        id="card-condition-after"
                        name="condition_after"
                        defaultValue={card?.condition_after ?? ''}
                    >
                        <option value="">—</option>
                        {cardConditions.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>

                <FormField
                    id="card-minutes"
                    label="Time spent (minutes)"
                    error={errors.restoration_time}
                >
                    <Input
                        id="card-minutes"
                        type="number"
                        min="0"
                        step="1"
                        inputMode="numeric"
                        value={minutes}
                        onChange={(event) => setMinutes(event.target.value)}
                    />
                    <input
                        type="hidden"
                        name="restoration_time"
                        value={minutes === '' ? '' : Number(minutes) * 60}
                    />
                </FormField>

                <FormField
                    id="card-rate-type"
                    label="Billing"
                    error={errors.rate_type}
                >
                    <NativeSelect
                        id="card-rate-type"
                        name="rate_type"
                        required
                        value={rateType}
                        onChange={(event) => setRateType(event.target.value)}
                    >
                        {rateTypes.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </FormField>

                <FormField
                    id="card-fee"
                    label={`Fee (${shop.currency})`}
                    error={errors.estimated_fee}
                    hint={
                        card?.quotedFee != null
                            ? `Approved fee ${formatMoney(card.quotedFee, shop.currency)}. Clear the field to use it.`
                            : manualFee !== ''
                              ? 'Uses the entered amount.'
                              : computedFee !== null
                                ? `Shop rate applies when blank (${formatMoney(computedFee, shop.currency)}).`
                                : `Enter a fee in ${shop.currency} or leave it unpriced.`
                    }
                >
                    <Input
                        id="card-fee"
                        name="estimated_fee"
                        type="number"
                        min="0"
                        step="0.01"
                        inputMode="decimal"
                        value={manualFee}
                        onChange={(event) => setManualFee(event.target.value)}
                        placeholder={
                            defaultFee === null
                                ? undefined
                                : Number(defaultFee).toFixed(2)
                        }
                    />
                </FormField>

                <FormField
                    id="card-declared-value"
                    label={`Declared value (${shop.currency})`}
                    error={errors.declared_value}
                    hint="What the customer says the card is worth. Stays off the bill."
                >
                    <Input
                        id="card-declared-value"
                        name="declared_value"
                        type="number"
                        min="0"
                        step="0.01"
                        inputMode="decimal"
                        defaultValue={card?.declared_value ?? ''}
                        placeholder="0.00"
                    />
                </FormField>

                <FormField
                    id="card-work"
                    label="Work done"
                    error={errors.work_done}
                >
                    <Textarea
                        id="card-work"
                        name="work_done"
                        rows={3}
                        defaultValue={card?.work_done ?? ''}
                        placeholder="Surface clean, corner press, edge whitening touch-up…"
                    />
                </FormField>
            </div>
        </div>
    );
}
