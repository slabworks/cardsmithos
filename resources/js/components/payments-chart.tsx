import {
    CategoryScale,
    Chart as ChartJS,
    Filler,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
    type ChartOptions,
    type ScriptableContext,
} from 'chart.js';
import { useEffect, useMemo, useState } from 'react';
import { Line } from 'react-chartjs-2';
import { formatMoney } from '@/lib/format';

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Filler,
    Legend,
    Tooltip,
);

type Point = {
    key: string;
    label: string;
    total: string;
    count: number;
    submissionTotal: string;
    submissionCount: number;
    oneOffTotal: string;
    oneOffCount: number;
};

type ChartColors = {
    submission: string;
    oneOff: string;
    tick: string;
    grid: string;
    tooltip: string;
    tooltipText: string;
};

const fallbackColors: ChartColors = {
    submission: 'oklch(0.646 0.222 41.116)',
    oneOff: 'oklch(0.6 0.118 184.704)',
    tick: 'oklch(0.556 0 0)',
    grid: 'oklch(0.922 0 0)',
    tooltip: 'oklch(1 0 0)',
    tooltipText: 'oklch(0.145 0 0)',
};

export default function PaymentsChart({
    points,
    currency,
}: {
    points: Point[];
    currency: string;
    granularity: 'day' | 'month';
}) {
    const colors = useChartColors();

    const data = useMemo(
        () => ({
            labels: points.map((point) => point.label),
            datasets: [
                areaDataset(
                    'Submissions',
                    points.map((point) => Number(point.submissionTotal)),
                    colors.submission,
                    colors.tooltip,
                ),
                areaDataset(
                    'One-off',
                    points.map((point) => Number(point.oneOffTotal)),
                    colors.oneOff,
                    colors.tooltip,
                ),
            ],
        }),
        [colors.oneOff, colors.submission, colors.tooltip, points],
    );

    const options = useMemo<ChartOptions<'line'>>(
        () => ({
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    position: 'top',
                    align: 'end',
                    labels: {
                        color: colors.tick,
                        boxWidth: 12,
                        boxHeight: 8,
                        usePointStyle: true,
                        pointStyle: 'circle',
                        font: { size: 12 },
                    },
                },
                tooltip: {
                    backgroundColor: colors.tooltip,
                    titleColor: colors.tooltipText,
                    bodyColor: colors.tooltipText,
                    borderColor: colors.grid,
                    borderWidth: 1,
                    padding: 10,
                    callbacks: {
                        label: (item) => {
                            const point = points[item.dataIndex];
                            const count =
                                item.datasetIndex === 0
                                    ? (point?.submissionCount ?? 0)
                                    : (point?.oneOffCount ?? 0);
                            const payments =
                                count === 1 ? '1 payment' : `${count} payments`;

                            return `${item.dataset.label}: ${formatMoney(item.parsed.y, currency)} · ${payments}`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: {
                        color: colors.tick,
                        maxRotation: 0,
                        autoSkip: true,
                        maxTicksLimit: points.length > 14 ? 8 : 12,
                        font: { size: 11 },
                    },
                },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: colors.grid },
                    ticks: {
                        color: colors.tick,
                        maxTicksLimit: 5,
                        font: { size: 11 },
                        callback: (value) =>
                            formatMoney(Number(value), currency),
                    },
                },
            },
        }),
        [
            colors.grid,
            colors.tick,
            colors.tooltip,
            colors.tooltipText,
            currency,
            points,
        ],
    );

    return (
        <div className="h-56">
            <Line data={data} options={options} />
            <p className="sr-only">
                {points
                    .map((point) => {
                        const submissions = paymentCount(point.submissionCount);
                        const oneOff = paymentCount(point.oneOffCount);

                        return `${point.label}: Submissions ${formatMoney(point.submissionTotal, currency)}, ${submissions}. One-off ${formatMoney(point.oneOffTotal, currency)}, ${oneOff}`;
                    })
                    .join('. ')}
            </p>
        </div>
    );
}

function useChartColors(): ChartColors {
    const [colors, setColors] = useState<ChartColors>(() =>
        typeof document === 'undefined' ? fallbackColors : readChartColors(),
    );

    useEffect(() => {
        const read = () => setColors(readChartColors());

        read();

        const observer = new MutationObserver(read);
        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });

        return () => observer.disconnect();
    }, []);

    return colors;
}

function readChartColors(): ChartColors {
    const styles = getComputedStyle(document.documentElement);
    const value = (name: string, fallback: string) =>
        styles.getPropertyValue(name).trim() || fallback;

    return {
        submission: value('--chart-1', fallbackColors.submission),
        oneOff: value('--chart-2', fallbackColors.oneOff),
        tick: value('--muted-foreground', fallbackColors.tick),
        grid: value('--border', fallbackColors.grid),
        tooltip: value('--popover', fallbackColors.tooltip),
        tooltipText: value('--popover-foreground', fallbackColors.tooltipText),
    };
}

function areaDataset(
    label: string,
    data: number[],
    stroke: string,
    tooltip: string,
) {
    return {
        label,
        data,
        borderColor: stroke,
        borderWidth: 2,
        fill: true,
        tension: 0.35,
        pointRadius: (context: ScriptableContext<'line'>) =>
            Number(context.raw) > 0 ? 3 : 0,
        pointHoverRadius: 5,
        pointBackgroundColor: stroke,
        pointBorderColor: tooltip,
        pointBorderWidth: 2,
        backgroundColor: (context: ScriptableContext<'line'>) =>
            gradientFill(context, stroke),
    };
}

function paymentCount(count: number): string {
    return count === 1 ? '1 payment' : `${count} payments`;
}

function gradientFill(
    context: ScriptableContext<'line'>,
    stroke: string,
): CanvasGradient | string {
    const { chart } = context;
    const { ctx, chartArea } = chart;

    if (!chartArea) {
        return 'transparent';
    }

    const gradient = ctx.createLinearGradient(
        0,
        chartArea.top,
        0,
        chartArea.bottom,
    );
    gradient.addColorStop(0, withAlpha(stroke, 0.45));
    gradient.addColorStop(1, withAlpha(stroke, 0));

    return gradient;
}

function withAlpha(color: string, alpha: number): string {
    const percent = Math.round(alpha * 100);

    if (color.startsWith('oklch(') && color.endsWith(')')) {
        return `${color.slice(0, -1)} / ${percent}%)`;
    }

    return color;
}
