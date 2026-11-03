import {
    Chart as ChartJS,
    Filler,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
    type ChartOptions,
    type ScriptableContext,
} from 'chart.js';
import { useMemo } from 'react';
import { Line } from 'react-chartjs-2';
import { formatMoney } from '@/lib/format';

ChartJS.register(LinearScale, PointElement, LineElement, Filler, Tooltip);

export type RevenueProjection = {
    points: { day: number; total: string }[];
    today: number;
    daysInMonth: number;
    projectedTotal: string;
};

export default function RevenueProjectionChart({
    projection,
    currency,
}: {
    projection: RevenueProjection;
    currency: string;
}) {
    const data = useMemo(() => {
        const actual = projection.points.map((point) => ({
            x: point.day,
            y: Number(point.total),
        }));
        const current = actual[actual.length - 1] ?? { x: 1, y: 0 };

        return {
            datasets: [
                {
                    label: 'Collected',
                    data: actual,
                    borderColor: 'oklch(0.646 0.222 41.116)',
                    backgroundColor: (context: ScriptableContext<'line'>) => {
                        const { ctx, chartArea } = context.chart;
                        if (!chartArea) return 'transparent';
                        const gradient = ctx.createLinearGradient(
                            0,
                            chartArea.top,
                            0,
                            chartArea.bottom,
                        );
                        gradient.addColorStop(
                            0,
                            'oklch(0.646 0.222 41.116 / 35%)',
                        );
                        gradient.addColorStop(
                            1,
                            'oklch(0.646 0.222 41.116 / 0%)',
                        );
                        return gradient;
                    },
                    fill: true,
                    tension: 0.35,
                    borderWidth: 3,
                    pointRadius: 0,
                    pointHoverRadius: 5,
                },
                {
                    label: 'Projected',
                    data:
                        projection.today < projection.daysInMonth
                            ? [
                                  current,
                                  {
                                      x: projection.daysInMonth,
                                      y: Number(projection.projectedTotal),
                                  },
                              ]
                            : [],
                    borderColor: 'oklch(0.6 0.118 184.704)',
                    borderDash: [6, 5],
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 5,
                    tension: 0,
                },
            ],
        };
    }, [projection]);

    const options = useMemo<ChartOptions<'line'>>(
        () => ({
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'nearest', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        title: (items) => `Day ${items[0]?.parsed.x}`,
                        label: (item) =>
                            `${item.dataset.label}: ${formatMoney(item.parsed.y, currency)}`,
                    },
                },
            },
            scales: {
                x: {
                    type: 'linear',
                    min: 1,
                    max: projection.daysInMonth,
                    grid: { display: false },
                    border: { display: false },
                    ticks: { maxTicksLimit: 7, precision: 0 },
                },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    ticks: {
                        maxTicksLimit: 5,
                        callback: (value) =>
                            formatMoney(Number(value), currency),
                    },
                },
            },
        }),
        [currency, projection.daysInMonth],
    );

    return (
        <div className="h-56">
            <Line data={data} options={options} />
        </div>
    );
}
