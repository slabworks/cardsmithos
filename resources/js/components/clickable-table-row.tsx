import { router, type InertiaLinkProps } from '@inertiajs/react';
import type { ComponentProps, MouseEvent } from 'react';
import { TableRow } from '@/components/ui/table';
import { cn, toUrl } from '@/lib/utils';

type Props = ComponentProps<typeof TableRow> & {
    href: NonNullable<InertiaLinkProps['href']>;
};

function isInteractiveTarget(target: EventTarget | null): boolean {
    return (
        target instanceof Element &&
        target.closest('a, button, input, select, textarea, label') !== null
    );
}

export default function ClickableTableRow({
    href,
    className,
    onClick,
    onAuxClick,
    ...props
}: Props) {
    const open = (event: MouseEvent<HTMLTableRowElement>, newTab: boolean) => {
        if (event.defaultPrevented || isInteractiveTarget(event.target)) {
            return;
        }

        if (newTab) {
            window.open(toUrl(href), '_blank', 'noopener');

            return;
        }

        router.visit(toUrl(href));
    };

    return (
        <TableRow
            className={cn('cursor-pointer', className)}
            onClick={(event) => {
                onClick?.(event);
                open(event, event.metaKey || event.ctrlKey);
            }}
            onAuxClick={(event) => {
                onAuxClick?.(event);

                if (event.button === 1) {
                    event.preventDefault();
                    open(event, true);
                }
            }}
            {...props}
        />
    );
}
