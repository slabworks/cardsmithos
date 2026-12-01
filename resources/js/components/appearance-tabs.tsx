import type { HTMLAttributes } from 'react';
import {
    sectionTabClassName,
    sectionTabListClassName,
} from '@/components/section-tabs';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

const appearances: { value: Appearance; label: string }[] = [
    { value: 'light', label: 'Light' },
    { value: 'dark', label: 'Dark' },
    { value: 'system', label: 'System' },
];

export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <div
            role="group"
            aria-label="Appearance"
            className={cn(sectionTabListClassName, className)}
            {...props}
        >
            {appearances.map(({ value, label }) => (
                <button
                    key={value}
                    type="button"
                    aria-pressed={appearance === value}
                    onClick={() => updateAppearance(value)}
                    className={sectionTabClassName(appearance === value)}
                >
                    {label}
                </button>
            ))}
        </div>
    );
}
