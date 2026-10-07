import { formatMoney } from '@/lib/format';

type Point = {
    key: string;
    label: string;
    total: string;
    count: number;
};

export default function PaymentsChart({
    points,
    currency,
    granularity,
}: {
    points: Point[];
    currency: string;
    granularity: 'day' | 'month';
}) {
    const max = Math.max(...points.map((point) => Number(point.total)), 0);

    return (
        <div className="flex flex-col gap-3">
            <p className="text-muted-foreground text-xs">
                {granularity === 'day' ? 'Each day' : 'Each month'}
            </p>
            <div className="overflow-x-auto">
                <div
                    className="flex h-44 items-end gap-1"
                    style={
                        points.length > 12
                            ? { minWidth: `${points.length * 2.25}rem` }
                            : undefined
                    }
                >
                    {points.map((point) => {
                        const amount = Number(point.total);
                        const height =
                            max > 0 && amount > 0
                                ? Math.max((amount / max) * 100, 4)
                                : 0;

                        return (
                            <div
                                key={point.key}
                                className="flex h-full min-w-8 flex-1 flex-col items-center justify-end gap-2"
                            >
                                <div className="flex w-full flex-1 items-end">
                                    <div
                                        className="bg-primary/80 w-full rounded-sm"
                                        style={{ height: `${height}%` }}
                                        title={`${point.label}: ${formatMoney(point.total, currency)}`}
                                    />
                                </div>
                                <span className="text-muted-foreground text-[10px] leading-none">
                                    {point.label}
                                </span>
                            </div>
                        );
                    })}
                </div>
            </div>
            <p className="sr-only">
                {points
                    .map((point) => {
                        const count =
                            point.count === 1
                                ? '1 payment'
                                : `${point.count} payments`;

                        return `${point.label}: ${formatMoney(point.total, currency)}, ${count}`;
                    })
                    .join('. ')}
            </p>
        </div>
    );
}
