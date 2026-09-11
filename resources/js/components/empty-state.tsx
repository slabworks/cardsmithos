import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export default function EmptyState({
    icon: Icon,
    title,
    description,
    action,
}: {
    icon: LucideIcon;
    title: string;
    description?: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed px-6 py-16 text-center">
            <div className="bg-muted flex size-12 items-center justify-center rounded-full">
                <Icon className="text-muted-foreground size-6" />
            </div>
            <div className="space-y-1">
                <p className="font-medium">{title}</p>
                {description ? (
                    <p className="text-muted-foreground max-w-sm text-sm">
                        {description}
                    </p>
                ) : null}
            </div>
            {action}
        </div>
    );
}
