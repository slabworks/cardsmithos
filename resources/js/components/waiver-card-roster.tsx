import { useHttp } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import FormField from '@/components/form-field';
import InquiryPhotoAnnotations from '@/components/inquiry-photo-annotations';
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

export type SuggestedWaiverCard = WaiverCard & { imageUrl: string | null };

type CardInput = Omit<WaiverCard, 'name'> & { card_name: string };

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
    issueOptions?: Option[];
    wizard?: boolean;
    onReadyChange?: (ready: boolean) => void;
    suggestedCards?: SuggestedWaiverCard[];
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
    issueOptions = [],
    wizard = false,
    complete = false,
    suggestedCards,
    onCompleteChange,
}: Omit<Props, 'disabled'> & {
    index: number;
    rowId: number;
    onRemove: () => void;
    complete?: boolean;
    onCompleteChange?: (rowId: number, complete: boolean) => void;
}) {
    const rowRef = useRef<HTMLDivElement>(null);
    const [step, setStep] = useState(0);
    const [photoCount, setPhotoCount] = useState(0);
    const stepLabels = ['Card', 'Damage', 'Photos'];

    const errorKey = Object.keys(errors).find((key) =>
        key.startsWith(`cards.${index}.`),
    );
    useEffect(() => {
        if (!wizard || !errorKey) return;
        const nextStep =
            errorKey.includes('.photos') ||
            errorKey.includes('.photo_annotations')
                ? 2
                : errorKey.includes('.issues') || errorKey.endsWith('.notes')
                  ? 1
                  : 0;
        setStep(nextStep);
        onCompleteChange?.(rowId, false);
    }, [errorKey, wizard, rowId, onCompleteChange]);

    function continueStep() {
        const panel = rowRef.current?.querySelector(
            `[data-card-step="${step}"]`,
        );
        if (!panel) return;
        for (const control of panel.querySelectorAll<
            HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement
        >('input, select, textarea')) {
            if (
                control instanceof HTMLTextAreaElement ||
                (control instanceof HTMLInputElement && control.type === 'text')
            ) {
                control.setCustomValidity(
                    control.required && !control.value.trim()
                        ? 'Please fill out this field.'
                        : '',
                );
            }
            if (!control.checkValidity()) {
                let disclosure = control.closest('details');
                while (disclosure) {
                    disclosure.open = true;
                    disclosure =
                        disclosure.parentElement?.closest('details') ?? null;
                }
                control.reportValidity();
                return;
            }
        }
        if (step < 2) {
            setStep(step + 1);
        } else {
            setPhotoCount(
                rowRef.current?.querySelector<HTMLInputElement>(
                    'input[type="file"]',
                )?.files?.length ?? 0,
            );
            onCompleteChange?.(rowId, true);
        }
    }

    const suggested = suggestedCards?.[rowId];
    const [card, setCard] = useState<CardInput>({
        catalog_card_id: suggested?.catalog_card_id ?? null,
        card_name: suggested?.name ?? '',
        tcg: suggested?.tcg ?? 'pokemon',
        collector_number: suggested?.collector_number ?? '',
        set_name: suggested?.set_name ?? '',
        notes: suggested?.notes ?? '',
    });
    const [selectedIssues, setSelectedIssues] = useState<string[]>([]);
    const [imageUrl, setImageUrl] = useState(suggested?.imageUrl ?? null);
    const [results, setResults] = useState<CatalogHit[]>([]);
    const [status, setStatus] = useState('');
    const [searchEnabled, setSearchEnabled] = useState(!suggested);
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
        if (
            !searchEnabled ||
            !searchable ||
            card.catalog_card_id !== null ||
            !card.card_name.trim()
        )
            return;
        const timer = window.setTimeout(() => {
            setStatus('Searching…');
            transformRef.current(() => ({
                q: card.card_name.trim(),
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
    }, [
        card.card_name,
        card.tcg,
        card.catalog_card_id,
        searchable,
        searchEnabled,
        searchUrl,
    ]);

    const prefix = `cards[${index}]`;
    const id = `roster-${rowId}`;
    return (
        <div
            ref={rowRef}
            className={
                wizard && !complete
                    ? 'space-y-4'
                    : 'space-y-4 rounded-xl border p-4'
            }
        >
            <div className="flex items-center justify-between gap-3">
                <h3 className="min-w-0 flex-1 text-sm font-medium wrap-break-word">
                    Card {index + 1}
                    {wizard && complete && card.card_name
                        ? ` · ${card.card_name}`
                        : ''}
                </h3>
                {wizard && complete ? (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="min-h-11 shrink-0"
                        aria-label={`Edit card ${index + 1}`}
                        onClick={() => {
                            setStep(0);
                            onCompleteChange?.(rowId, false);
                        }}
                    >
                        Edit
                    </Button>
                ) : null}
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0"
                    onClick={onRemove}
                    aria-label={`Remove card ${index + 1}`}
                >
                    <X className="size-4" aria-hidden="true" />
                </Button>
            </div>
            {wizard && complete ? (
                <div className="space-y-2">
                    <p className="text-muted-foreground text-sm">
                        {[card.set_name, card.collector_number]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        {selectedIssues.map((value) => (
                            <span
                                key={value}
                                className="bg-muted rounded-full px-3 py-1 text-xs"
                            >
                                {issueOptions.find(
                                    (issue) => issue.value === value,
                                )?.label ?? value}
                            </span>
                        ))}
                    </div>
                    <p className="text-muted-foreground text-xs">
                        {photoCount} photo{photoCount === 1 ? '' : 's'}
                    </p>
                </div>
            ) : null}
            <div hidden={wizard && complete} className="space-y-4">
                {wizard ? (
                    <ol
                        aria-label={`Card ${index + 1} progress`}
                        className="grid grid-cols-3 gap-2 text-center text-xs"
                    >
                        {stepLabels.map((label, position) => (
                            <li
                                key={label}
                                aria-current={
                                    step === position ? 'step' : undefined
                                }
                                className={`border-b-2 pb-2 ${position <= step ? 'border-primary font-medium' : 'border-muted text-muted-foreground'}`}
                            >
                                {label}
                            </li>
                        ))}
                    </ol>
                ) : null}
                <div
                    data-card-step="0"
                    hidden={wizard && step !== 0}
                    className="space-y-4"
                >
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
                            className={wizard ? 'h-12 text-base' : undefined}
                            id={`${id}-game`}
                            name={`${prefix}[tcg]`}
                            value={card.tcg}
                            onChange={(event) => {
                                setSearchEnabled(true);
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
                        id={`${id}-card_name`}
                        label="Card"
                        error={
                            errors[`cards.${index}.card_name`] ??
                            errors[`cards.${index}.catalog_card_id`]
                        }
                        hint={
                            wizard
                                ? undefined
                                : searchable
                                  ? 'Search by name, number, or set, or enter details manually.'
                                  : 'Enter your card details manually.'
                        }
                    >
                        <Input
                            className={wizard ? 'h-12' : undefined}
                            id={`${id}-card_name`}
                            name={`${prefix}[card_name]`}
                            required
                            maxLength={255}
                            value={card.card_name}
                            autoComplete="off"
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            {...{ writingsuggestions: 'false' }}
                            placeholder="Charizard 4/102 Base Set"
                            onFocus={() => setSearchEnabled(true)}
                            onChange={(event) => {
                                setCard({
                                    ...card,
                                    card_name: event.target.value,
                                    catalog_card_id: null,
                                    set_name: '',
                                    collector_number: '',
                                });
                                setImageUrl(null);
                            }}
                        />
                    </FormField>
                    <p
                        role="status"
                        className="text-muted-foreground text-sm empty:hidden"
                    >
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
                                                card_name: hit.name,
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
                    {imageUrl ? (
                        <img
                            src={imageUrl}
                            alt={card.card_name}
                            className="w-24 rounded object-contain"
                        />
                    ) : null}
                    <details
                        open={
                            !wizard ||
                            Boolean(
                                errors[`cards.${index}.set_name`] ||
                                errors[`cards.${index}.collector_number`],
                            ) ||
                            undefined
                        }
                    >
                        <summary
                            className={
                                wizard
                                    ? 'text-muted-foreground min-h-11 cursor-pointer py-3 text-sm'
                                    : 'hidden'
                            }
                        >
                            Set & number{' '}
                            <span className="text-xs">(optional)</span>
                        </summary>
                        <div className="grid grid-cols-2 gap-3">
                            <FormField
                                id={`${id}-set`}
                                label="Set"
                                error={errors[`cards.${index}.set_name`]}
                            >
                                <Input
                                    id={`${id}-set`}
                                    className={wizard ? 'h-12' : undefined}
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
                                label="Number"
                                error={
                                    errors[`cards.${index}.collector_number`]
                                }
                            >
                                <Input
                                    id={`${id}-number`}
                                    className={wizard ? 'h-12' : undefined}
                                    name={`${prefix}[collector_number]`}
                                    maxLength={255}
                                    value={card.collector_number ?? ''}
                                    onChange={(event) =>
                                        setCard({
                                            ...card,
                                            collector_number:
                                                event.target.value,
                                            catalog_card_id: null,
                                        })
                                    }
                                />
                            </FormField>
                        </div>
                    </details>
                </div>
                <div
                    data-card-step="1"
                    hidden={wizard && step !== 1}
                    className="space-y-4"
                >
                    {issueOptions.length > 0 ? (
                        <fieldset
                            aria-describedby={`${id}-issues-error`}
                            className="space-y-3"
                        >
                            <legend className="text-sm font-medium">
                                What needs fixing?
                            </legend>
                            <div className="grid grid-cols-2 gap-2">
                                {issueOptions.map((issue, issueIndex) => (
                                    <label
                                        key={issue.value}
                                        className={`flex min-h-12 cursor-pointer items-center gap-2 rounded-lg border p-3 text-sm ${selectedIssues.includes(issue.value) ? 'border-primary bg-primary/5' : ''}`}
                                    >
                                        <input
                                            type="checkbox"
                                            name={`${prefix}[issues][]`}
                                            value={issue.value}
                                            checked={selectedIssues.includes(
                                                issue.value,
                                            )}
                                            required={
                                                issueIndex === 0 &&
                                                selectedIssues.length === 0
                                            }
                                            aria-invalid={Boolean(
                                                errors[`cards.${index}.issues`],
                                            )}
                                            className="accent-primary size-4 shrink-0"
                                            onChange={(event) =>
                                                setSelectedIssues((current) =>
                                                    event.target.checked
                                                        ? [
                                                              ...current,
                                                              issue.value,
                                                          ]
                                                        : current.filter(
                                                              (value) =>
                                                                  value !==
                                                                  issue.value,
                                                          ),
                                                )
                                            }
                                        />
                                        {issue.label}
                                    </label>
                                ))}
                            </div>
                            <p
                                id={`${id}-issues-error`}
                                role="alert"
                                className="text-destructive text-sm empty:hidden"
                            >
                                {
                                    Object.entries(errors).find(
                                        ([key]) =>
                                            key === `cards.${index}.issues` ||
                                            key.startsWith(
                                                `cards.${index}.issues.`,
                                            ),
                                    )?.[1]
                                }
                            </p>
                        </fieldset>
                    ) : null}
                    <FormField
                        id={`${id}-notes`}
                        label={
                            selectedIssues.includes('other')
                                ? 'Describe the issue'
                                : 'Notes (optional)'
                        }
                        error={errors[`cards.${index}.notes`]}
                    >
                        <Textarea
                            id={`${id}-notes`}
                            required={selectedIssues.includes('other')}
                            name={`${prefix}[notes]`}
                            maxLength={2000}
                            rows={3}
                            placeholder="Anything else?"
                            value={card.notes ?? ''}
                            onChange={(event) =>
                                setCard({ ...card, notes: event.target.value })
                            }
                        />
                    </FormField>
                </div>
                <div
                    data-card-step="2"
                    hidden={wizard && step !== 2}
                    className="space-y-4"
                >
                    {damagePhotos ? (
                        <InquiryPhotoAnnotations
                            id={`${id}-photos`}
                            prefix={prefix}
                            error={
                                Object.entries(errors).find(
                                    ([key]) =>
                                        key.startsWith(
                                            `cards.${index}.photos`,
                                        ) ||
                                        key.startsWith(
                                            `cards.${index}.photo_annotations`,
                                        ),
                                )?.[1]
                            }
                        />
                    ) : null}
                </div>
                {wizard ? (
                    <div className="bg-background sticky bottom-0 z-10 flex gap-3 border-t py-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
                        {step > 0 ? (
                            <Button
                                type="button"
                                variant="outline"
                                className="text-foreground min-h-12 min-w-20 shrink-0 appearance-none"
                                onClick={() => setStep(step - 1)}
                            >
                                Back
                            </Button>
                        ) : null}
                        <Button
                            type="button"
                            className="min-h-12 flex-1 appearance-none text-base"
                            onClick={continueStep}
                        >
                            {step === 2 ? 'Save card' : 'Continue'}
                        </Button>
                    </div>
                ) : null}
            </div>
            {errors[`cards.${index}`] ? (
                <p className="text-destructive text-sm">
                    {errors[`cards.${index}`]}
                </p>
            ) : null}
        </div>
    );
}

export default function WaiverCardRoster(props: Props) {
    const [rows, setRows] = useState<number[]>(() =>
        props.damagePhotos
            ? [0]
            : (props.suggestedCards ?? []).map((_, index) => index),
    );
    const nextId = useRef(rows.length);
    const [completedRows, setCompletedRows] = useState<Set<number>>(new Set());
    const ready =
        rows.length > 0 && rows.every((rowId) => completedRows.has(rowId));
    const updateComplete = useCallback((rowId: number, complete: boolean) => {
        setCompletedRows((current) => {
            if (current.has(rowId) === complete) return current;
            const next = new Set(current);
            if (complete) next.add(rowId);
            else next.delete(rowId);
            return next;
        });
    }, []);
    useEffect(() => {
        if (props.wizard) props.onReadyChange?.(ready);
    }, [ready, props.wizard, props.onReadyChange]);
    return (
        <fieldset disabled={props.disabled} className="space-y-4">
            <legend
                className={props.wizard ? 'sr-only' : 'text-lg font-semibold'}
            >
                {props.damagePhotos
                    ? 'Cards to review'
                    : 'Cards you’re sending (optional)'}
            </legend>
            {!props.wizard ? (
                <p className="text-muted-foreground text-sm">
                    {props.damagePhotos
                        ? 'Find a card or enter its details.'
                        : 'List the cards in this package and any damage you’d like us to know about. Add each copy separately. Your list is saved when you sign the waiver.'}
                </p>
            ) : null}
            {rows.map((rowId, index) => (
                <RosterRow
                    key={rowId}
                    {...props}
                    rowId={rowId}
                    complete={completedRows.has(rowId)}
                    onCompleteChange={updateComplete}
                    index={index}
                    onRemove={() =>
                        setRows(rows.filter((row) => row !== rowId))
                    }
                />
            ))}
            {props.errors.cards ? (
                <p className="text-destructive text-sm">{props.errors.cards}</p>
            ) : null}
            {!props.wizard || ready || rows.length === 0 ? (
                <Button
                    type="button"
                    variant="outline"
                    className={props.wizard ? 'min-h-12 w-full' : undefined}
                    disabled={
                        rows.length >= (props.damagePhotos ? 20 : 100) ||
                        (props.wizard && !ready && rows.length > 0)
                    }
                    onClick={() => setRows([...rows, nextId.current++])}
                >
                    {props.wizard && rows.length > 0
                        ? '+ Add another card'
                        : 'Add a card'}
                </Button>
            ) : null}
        </fieldset>
    );
}
