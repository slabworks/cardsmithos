import { useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';
import { searchCards } from '@/routes/repair-bible';
import type { BibleCard } from '@/pages/repair-bible/index';

export type RepairCardMatch = BibleCard & { imageUrl: string | null };
export function CardMatchPhoto({ card }: { card: RepairCardMatch }) {
    if (!card.imageUrl) return null;
    return (
        <img
            src={card.imageUrl}
            alt=""
            loading="lazy"
            width={64}
            height={90}
            className="h-24 w-16 shrink-0 rounded object-contain"
        />
    );
}

export function RepairCardSearch({
    query,
    onQuery,
    onSelect,
    label,
    name,
    setId,
    hasEntries = false,
    placeholder = 'Name, set, or collector number',
}: {
    query: string;
    onQuery: (value: string) => void;
    onSelect: (card: RepairCardMatch) => void;
    label: string;
    name?: string;
    setId?: number | null;
    hasEntries?: boolean;
    placeholder?: string;
}) {
    const [results, setResults] = useState<RepairCardMatch[]>([]);
    const [message, setMessage] = useState('');
    useEffect(() => {
        setResults([]);
        setMessage('');
        if (!query.trim()) return;
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setMessage('Searching…');
            try {
                const response = await fetch(
                    searchCards.url({
                        query: {
                            q: query.trim(),
                            set_id: setId ?? undefined,
                            has_entries: hasEntries ? 1 : undefined,
                        },
                    }),
                    {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    },
                );
                if (!response.ok) throw new Error('Search failed');
                const { cards }: { cards: RepairCardMatch[] } =
                    await response.json();
                if (controller.signal.aborted) return;
                setResults(cards);
                setMessage(cards.length ? '' : 'No matching cards.');
            } catch {
                if (!controller.signal.aborted)
                    setMessage('Card search is unavailable. Try again.');
            }
        }, 250);
        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [query, setId, hasEntries]);
    return (
        <div className="min-w-0 flex-1">
            <label>
                {label}
                <Input
                    type="search"
                    name={name}
                    value={query}
                    onChange={(e) => onQuery(e.target.value)}
                    placeholder={placeholder}
                    maxLength={120}
                    autoComplete="off"
                />
            </label>
            <p role="status" className="text-muted-foreground text-sm">
                {message}
            </p>
            {results.length > 0 && (
                <ul
                    aria-label="Matching cards"
                    className="max-h-52 overflow-y-auto rounded-md border"
                >
                    {results.map((card) => (
                        <li key={card.id}>
                            <button
                                type="button"
                                className="hover:bg-muted focus:bg-muted flex w-full items-center gap-3 px-3 py-2 text-left"
                                onClick={() => onSelect(card)}
                            >
                                <CardMatchPhoto card={card} />
                                <span>
                                    <strong>
                                        {card.name} {card.number}
                                    </strong>
                                    <span className="text-muted-foreground block text-sm">
                                        {card.set.name} · {card.set.context}
                                    </span>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
