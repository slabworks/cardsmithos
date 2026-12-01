import { cn } from '@/lib/utils';

export const sectionTabListClassName =
    'flex min-w-0 max-w-full gap-2 overflow-x-auto border-b sm:gap-7';

export function sectionTabClassName(active: boolean) {
    return cn(
        'inline-flex min-h-11 shrink-0 items-center justify-center border-b-2 px-1 text-sm font-medium whitespace-nowrap outline-offset-[-3px] transition-colors focus-visible:outline-2',
        active
            ? 'text-foreground border-current'
            : 'text-muted-foreground hover:text-foreground border-transparent',
    );
}

export function SectionTabLabel({
    label,
    shortLabel,
}: {
    label: string;
    shortLabel?: string;
}) {
    if (!shortLabel || shortLabel === label) {
        return label;
    }

    return (
        <>
            <span aria-hidden="true" className="sm:hidden">
                {shortLabel}
            </span>
            <span className="sr-only sm:not-sr-only">{label}</span>
        </>
    );
}
