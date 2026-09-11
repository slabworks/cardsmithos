import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

export function Pagination<T>({ paginator }: { paginator: Paginated<T> }) {
    if (paginator.last_page <= 1) {
        return null;
    }

    const previous = paginator.links[0];
    const next = paginator.links[paginator.links.length - 1];

    return (
        <div className="flex items-center justify-between gap-4 pt-2">
            <p className="text-muted-foreground text-sm">
                Showing {paginator.from ?? 0}–{paginator.to ?? 0} of{' '}
                {paginator.total}
            </p>
            <div className="flex items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    asChild
                    disabled={!previous?.url}
                >
                    {previous?.url ? (
                        <Link href={previous.url} preserveScroll>
                            Previous
                        </Link>
                    ) : (
                        <span>Previous</span>
                    )}
                </Button>
                <span className="text-muted-foreground text-sm">
                    Page {paginator.current_page} of {paginator.last_page}
                </span>
                <Button
                    variant="outline"
                    size="sm"
                    asChild
                    disabled={!next?.url}
                >
                    {next?.url ? (
                        <Link href={next.url} preserveScroll>
                            Next
                        </Link>
                    ) : (
                        <span>Next</span>
                    )}
                </Button>
            </div>
        </div>
    );
}
