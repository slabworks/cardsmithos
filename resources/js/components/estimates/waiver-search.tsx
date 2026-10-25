import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate } from '@/lib/format';
import { waivers as searchWaivers } from '@/routes/estimates';

export type WaiverOption = {
    id: number;
    signerName: string;
    signerEmail: string;
    cardCount: number;
    signedAt: string | null;
};

type Props = {
    selected: WaiverOption | null;
    onSelect: (waiver: WaiverOption) => void;
};

function isWaiver(value: unknown): value is WaiverOption {
    if (value === null || typeof value !== 'object') {
        return false;
    }

    return (
        'id' in value &&
        typeof value.id === 'number' &&
        'signerName' in value &&
        typeof value.signerName === 'string' &&
        'signerEmail' in value &&
        typeof value.signerEmail === 'string' &&
        'cardCount' in value &&
        typeof value.cardCount === 'number'
    );
}

export default function WaiverSearch({ selected, onSelect }: Props) {
    const slug = useCurrentTeamSlug();
    const { get } = useHttp();
    const getRef = useRef(get);
    const requestId = useRef(0);
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState<WaiverOption[]>([]);
    const [settledQuery, setSettledQuery] = useState<string | null>(null);

    useEffect(() => {
        getRef.current = get;
    }, [get]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const current = ++requestId.current;
        const handle = window.setTimeout(() => {
            void getRef.current(
                searchWaivers.url(slug, { query: { q: query } }),
                {
                    onSuccess: (response) => {
                        if (current !== requestId.current) {
                            return;
                        }

                        const matches =
                            response !== null &&
                            typeof response === 'object' &&
                            'waivers' in response &&
                            Array.isArray(response.waivers)
                                ? response.waivers.filter(isWaiver)
                                : [];
                        setResults(matches);
                        setSettledQuery(query);
                    },
                },
            );
        }, 200);

        return () => window.clearTimeout(handle);
    }, [open, query, slug]);

    const waiting = settledQuery !== query;
    const label = (waiver: WaiverOption) =>
        `${waiver.signerName} · ${waiver.signerEmail}`;

    return (
        <div className="relative">
            <Input
                id="waiver"
                role="combobox"
                aria-expanded={open}
                aria-controls="waiver-results"
                aria-autocomplete="list"
                autoComplete="off"
                placeholder="Search by name or email"
                value={open ? query : selected ? label(selected) : ''}
                onFocus={() => {
                    setQuery('');
                    setOpen(true);
                }}
                onBlur={() => setOpen(false)}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setOpen(true);
                }}
            />
            {open ? (
                <ul
                    id="waiver-results"
                    role="listbox"
                    className="bg-popover absolute z-10 mt-1 max-h-72 w-full overflow-auto rounded-md border shadow-md"
                >
                    {waiting || results.length === 0 ? (
                        <li className="text-muted-foreground px-3 py-2 text-sm">
                            {waiting
                                ? 'Searching…'
                                : query.trim() === ''
                                  ? 'No signed waivers yet.'
                                  : 'No signed waivers match that search.'}
                        </li>
                    ) : (
                        results.map((waiver) => (
                            <li
                                key={waiver.id}
                                role="option"
                                aria-selected={selected?.id === waiver.id}
                            >
                                <button
                                    type="button"
                                    className="hover:bg-accent w-full px-3 py-2 text-left text-sm"
                                    onMouseDown={(event) =>
                                        event.preventDefault()
                                    }
                                    onClick={() => {
                                        onSelect(waiver);
                                        setOpen(false);
                                        setQuery('');
                                    }}
                                >
                                    <span className="font-medium">
                                        {waiver.signerName}
                                    </span>
                                    <span className="text-muted-foreground block">
                                        {waiver.signerEmail} ·{' '}
                                        {waiver.cardCount} cards · signed{' '}
                                        {formatDate(waiver.signedAt)}
                                    </span>
                                </button>
                            </li>
                        ))
                    )}
                </ul>
            ) : null}
        </div>
    );
}
