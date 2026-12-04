import { Badge } from '@/components/ui/badge';

export function RepairBadges({
    status,
    damageLabels,
}: {
    status: string | null;
    damageLabels: string[];
}) {
    if (!status && !damageLabels.length) return null;
    return (
        <div className="my-2 flex items-start gap-3">
            <div className="flex min-w-0 flex-1 flex-wrap gap-1.5">
                {damageLabels.map((label) => (
                    <Badge
                        key={label}
                        variant="outline"
                        className="rounded-full border-black bg-white whitespace-normal text-black"
                    >
                        {label}
                    </Badge>
                ))}
            </div>
            {status && (
                <Badge
                    className={
                        status === 'success'
                            ? 'rounded-full border-emerald-200 bg-emerald-50 text-emerald-800'
                            : 'rounded-full border-rose-200 bg-rose-50 text-rose-800'
                    }
                >
                    {status === 'success' ? 'Success' : 'Failure'}
                </Badge>
            )}
        </div>
    );
}
