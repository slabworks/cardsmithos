export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

export function formatMoney(
    amount: string | number | null | undefined,
    currency: string = 'USD',
): string {
    if (amount === null || amount === undefined || amount === '') {
        return '—';
    }

    const value = typeof amount === 'string' ? Number(amount) : amount;

    try {
        return new Intl.NumberFormat(undefined, {
            style: 'currency',
            currency,
        }).format(value);
    } catch {
        return `${currency} ${value.toFixed(2)}`;
    }
}

/**
 * Seconds -> "1h 30m".
 */
export function formatDuration(seconds: number | null | undefined): string {
    if (!seconds) {
        return '—';
    }

    const hours = Math.floor(seconds / 3600);
    const minutes = Math.round((seconds % 3600) / 60);

    if (hours === 0) {
        return `${minutes}m`;
    }

    return minutes === 0 ? `${hours}h` : `${hours}h ${minutes}m`;
}

/**
 * Seconds -> decimal hours with two places, for invoices.
 */
export function secondsToHours(seconds: number | null | undefined): number {
    return seconds ? Math.round((seconds / 3600) * 100) / 100 : 0;
}
