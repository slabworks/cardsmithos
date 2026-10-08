import { useEffect, useRef, useState, type CSSProperties } from 'react';
import { cn } from '@/lib/utils';
import type { CardPhotoMark } from '@/types';

type Size = { w: number; h: number };

export default function CardPhotoMarkOverlay({
    marks,
}: {
    marks: CardPhotoMark[];
}) {
    const frameRef = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState<Size>({ w: 0, h: 0 });

    useEffect(() => {
        const frame = frameRef.current;

        if (!frame) {
            return;
        }

        const measure = () => {
            setSize({ w: frame.clientWidth, h: frame.clientHeight });
        };

        measure();

        const observer = new ResizeObserver(measure);
        observer.observe(frame);

        return () => observer.disconnect();
    }, []);

    if (marks.length === 0) {
        return null;
    }

    return (
        <div ref={frameRef} className="pointer-events-none absolute inset-0">
            {size.w > 0 ? (
                <svg
                    className="absolute inset-0 size-full"
                    viewBox={`0 0 ${size.w} ${size.h}`}
                    aria-hidden="true"
                >
                    {marks.map((mark) => (
                        <MarkShape
                            key={mark.id}
                            type={mark.type}
                            geometry={mark.geometry}
                            completed={mark.completed}
                            selected={false}
                            size={size}
                        />
                    ))}
                </svg>
            ) : null}
            {marks.map((mark) => (
                <MarkLabel
                    key={mark.id}
                    type={mark.type}
                    geometry={mark.geometry}
                    label={mark.label}
                    completed={mark.completed}
                    selected={false}
                />
            ))}
        </div>
    );
}

export function MarkShape({
    type,
    geometry,
    completed,
    selected,
    size,
    dashed = false,
}: {
    type: CardPhotoMark['type'];
    geometry: CardPhotoMark['geometry'];
    completed: boolean;
    selected: boolean;
    size: Size;
    dashed?: boolean;
}) {
    const color = completed ? '#059669' : '#dc2626';
    const fill = completed ? 'rgb(5 150 105 / 0.15)' : 'rgb(220 38 38 / 0.16)';
    const strokeWidth = selected ? 3.5 : 2.5;

    if (type === 'circle' && 'width' in geometry) {
        const cx = (geometry.x + geometry.width / 2) * size.w;
        const cy = (geometry.y + geometry.height / 2) * size.h;
        const rx = (geometry.width / 2) * size.w;
        const ry = (geometry.height / 2) * size.h;

        return (
            <ellipse
                cx={cx}
                cy={cy}
                rx={Math.max(rx, 0)}
                ry={Math.max(ry, 0)}
                fill={fill}
                stroke={color}
                strokeWidth={strokeWidth}
                strokeDasharray={dashed ? '6 4' : undefined}
            />
        );
    }

    if (type === 'arrow' && 'x1' in geometry) {
        const x1 = geometry.x1 * size.w;
        const y1 = geometry.y1 * size.h;
        const x2 = geometry.x2 * size.w;
        const y2 = geometry.y2 * size.h;
        const angle = Math.atan2(y2 - y1, x2 - x1);
        const head = 14;
        const wing = Math.PI / 7;

        return (
            <g
                fill={color}
                stroke={color}
                strokeWidth={strokeWidth}
                strokeLinecap="round"
                strokeLinejoin="round"
                strokeDasharray={dashed ? '6 4' : undefined}
            >
                <line x1={x1} y1={y1} x2={x2} y2={y2} fill="none" />
                <polygon
                    points={`${x2},${y2} ${x2 - head * Math.cos(angle - wing)},${y2 - head * Math.sin(angle - wing)} ${x2 - head * Math.cos(angle + wing)},${y2 - head * Math.sin(angle + wing)}`}
                    stroke="none"
                />
            </g>
        );
    }

    if ('x' in geometry) {
        const x = geometry.x * size.w;
        const y = geometry.y * size.h;

        return <circle cx={x} cy={y} r={4} fill={color} />;
    }

    return null;
}

export function MarkLabel({
    type,
    geometry,
    label,
    completed,
    selected,
}: {
    type: CardPhotoMark['type'];
    geometry: CardPhotoMark['geometry'];
    label: string;
    completed: boolean;
    selected: boolean;
}) {
    return (
        <span
            className={cn(
                'pointer-events-none absolute rounded px-1.5 py-0.5 text-xs font-medium whitespace-nowrap text-white',
                completed ? 'bg-emerald-700/85 line-through' : 'bg-red-600/90',
                selected && 'ring-2 ring-white',
            )}
            style={labelStyle(type, geometry)}
        >
            {label}
        </span>
    );
}

function labelStyle(
    type: CardPhotoMark['type'],
    geometry: CardPhotoMark['geometry'],
): CSSProperties {
    if (type === 'circle' && 'width' in geometry) {
        const above = geometry.y >= 0.06;

        return {
            left: `${(geometry.x + geometry.width / 2) * 100}%`,
            top: `${geometry.y * 100}%`,
            transform: above ? 'translate(-50%, -100%)' : 'translate(-50%, 0)',
        };
    }

    if (type === 'arrow' && 'x2' in geometry) {
        return {
            left: `${geometry.x2 * 100}%`,
            top: `${geometry.y2 * 100}%`,
            transform: 'translate(-50%, calc(-100% - 8px))',
        };
    }

    if ('x' in geometry) {
        return {
            left: `${geometry.x * 100}%`,
            top: `${geometry.y * 100}%`,
        };
    }

    return {};
}
