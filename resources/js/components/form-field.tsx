import type { PropsWithChildren } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Props = PropsWithChildren<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    className?: string;
}>;

export default function FormField({
    id,
    label,
    error,
    hint,
    className,
    children,
}: Props) {
    return (
        <div className={cn('grid gap-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && !error ? (
                <p className="text-muted-foreground text-xs">{hint}</p>
            ) : null}
            <InputError message={error} />
        </div>
    );
}
