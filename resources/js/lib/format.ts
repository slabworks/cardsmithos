export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const dateOnly = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
    const date = dateOnly
        ? new Date(
              Number(dateOnly[1]),
              Number(dateOnly[2]) - 1,
              Number(dateOnly[3]),
          )
        : new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return date.toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

/**
 * Format a calendar date (YYYY-MM-DD) in the viewer's local timezone.
 */
export function formatCalendarDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    if (!year || !month || !day) {
        return '—';
    }

    return new Date(year, month - 1, day).toLocaleDateString(undefined, {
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
