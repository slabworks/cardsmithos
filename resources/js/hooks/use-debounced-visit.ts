import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

export function useDebouncedVisit(delay = 300): {
    schedule: (url: string) => void;
    flush: (url: string) => void;
} {
    const timer = useRef<number | null>(null);

    useEffect(() => {
        return () => {
            if (timer.current !== null) {
                window.clearTimeout(timer.current);
            }
        };
    }, []);

    function visit(url: string): void {
        router.get(
            url,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function schedule(url: string): void {
        if (timer.current !== null) {
            window.clearTimeout(timer.current);
        }

        timer.current = window.setTimeout(() => {
            timer.current = null;
            visit(url);
        }, delay);
    }

    function flush(url: string): void {
        if (timer.current !== null) {
            window.clearTimeout(timer.current);
            timer.current = null;
        }

        visit(url);
    }

    return { schedule, flush };
}
