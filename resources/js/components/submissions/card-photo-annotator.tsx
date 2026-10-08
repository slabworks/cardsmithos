import { router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Circle, Trash2, Type } from 'lucide-react';
import {
    useEffect,
    useId,
    useRef,
    useState,
    type FormEvent,
    type PointerEvent as ReactPointerEvent,
} from 'react';
import FormField from '@/components/form-field';
import {
    MarkLabel,
    MarkShape,
} from '@/components/submissions/card-photo-mark-overlay';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import {
    destroy,
    store,
    update,
} from '@/routes/submissions/cards/photos/marks';
import type {
    ArrowGeometry,
    CardPhoto,
    CardPhotoMark,
    CircleGeometry,
    TextGeometry,
} from '@/types';

type Tool = 'circle' | 'arrow' | 'text';

type Point = { x: number; y: number };

type Draft =
    | { type: 'circle'; geometry: CircleGeometry }
    | { type: 'arrow'; geometry: ArrowGeometry }
    | { type: 'text'; geometry: TextGeometry };

type Drag =
    | { kind: 'draw'; tool: 'circle' | 'arrow'; origin: Point; current: Point }
    | {
          kind: 'move';
          id: number;
          type: CardPhotoMark['type'];
          origin: Point;
          current: Point;
          geometry: CardPhotoMark['geometry'];
      };

type Props = {
    slug: string;
    submissionId: number;
    cardId: number;
    photo: CardPhoto;
    onBack: () => void;
};

const hints: Record<Tool, string> = {
    circle: 'Drag around the issue, then name it.',
    arrow: 'Drag to point at the issue, then name it.',
    text: 'Click where the label should sit, then name it.',
};

export default function CardPhotoAnnotator({
    slug,
    submissionId,
    cardId,
    photo,
    onBack,
}: Props) {
    const nameId = useId();
    const slotRef = useRef<HTMLDivElement>(null);
    const frameRef = useRef<HTMLDivElement>(null);
    const nameRef = useRef<HTMLInputElement>(null);
    const dragRef = useRef<Drag | null>(null);
    const [tool, setTool] = useState<Tool>('circle');
    const [ratio, setRatio] = useState<number | null>(null);
    const [slot, setSlot] = useState({ w: 0, h: 0 });
    const [size, setSize] = useState({ w: 0, h: 0 });
    const [drag, setDrag] = useState<Drag | null>(null);
    const [pending, setPending] = useState<Draft | null>(null);
    const [label, setLabel] = useState('');
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [editingLabel, setEditingLabel] = useState('');
    const [saving, setSaving] = useState(false);
    const [formError, setFormError] = useState<string | null>(null);
    const marks = photo.marks ?? [];
    const completedCount = marks.filter((mark) => mark.completed).length;
    const ids: [string, number, number, number] = [
        slug,
        submissionId,
        cardId,
        photo.id,
    ];

    useEffect(() => {
        const slotEl = slotRef.current;

        if (!slotEl) {
            return;
        }

        const measure = () => {
            setSlot({ w: slotEl.clientWidth, h: slotEl.clientHeight });
        };

        measure();

        const observer = new ResizeObserver(measure);
        observer.observe(slotEl);

        return () => observer.disconnect();
    }, []);

    useEffect(() => {
        const frame = frameRef.current;

        if (!frame || ratio === null) {
            return;
        }

        const measure = () => {
            setSize({ w: frame.clientWidth, h: frame.clientHeight });
        };

        measure();

        const observer = new ResizeObserver(measure);
        observer.observe(frame);

        return () => observer.disconnect();
    }, [ratio]);

    useEffect(() => {
        if (pending) {
            nameRef.current?.focus();
        }
    }, [pending]);

    useEffect(() => {
        function onKey(event: KeyboardEvent) {
            if (event.key !== 'Escape') {
                return;
            }

            if (pending === null && editingId === null && drag === null) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            setPending(null);
            setLabel('');
            setFormError(null);
            setEditingId(null);
            dragRef.current = null;
            setDrag(null);
        }

        window.addEventListener('keydown', onKey, true);

        return () => window.removeEventListener('keydown', onKey, true);
    }, [pending, editingId, drag]);

    function pointFrom(event: ReactPointerEvent<HTMLDivElement>): Point {
        const rect = event.currentTarget.getBoundingClientRect();

        return {
            x: clamp01((event.clientX - rect.left) / (rect.width || 1)),
            y: clamp01((event.clientY - rect.top) / (rect.height || 1)),
        };
    }

    function shownGeometry(mark: CardPhotoMark): CardPhotoMark['geometry'] {
        if (drag?.kind === 'move' && drag.id === mark.id) {
            return translateGeometry(
                drag.type,
                drag.geometry,
                drag.origin,
                drag.current,
            );
        }

        return mark.geometry;
    }

    function onPointerDown(event: ReactPointerEvent<HTMLDivElement>) {
        if (event.button !== 0 || saving || pending || size.w < 1) {
            return;
        }

        try {
            event.currentTarget.setPointerCapture(event.pointerId);
        } catch {
            // The pointer is already gone, so drawing continues without capture.
        }

        const point = pointFrom(event);
        const hit = [...marks]
            .reverse()
            .find((mark) => hitsMark(point, mark, size));

        if (hit) {
            setSelectedId(hit.id);
            rememberDrag({
                kind: 'move',
                id: hit.id,
                type: hit.type,
                origin: point,
                current: point,
                geometry: hit.geometry,
            });

            return;
        }

        setSelectedId(null);

        if (tool === 'text') {
            rememberDrag(null);
            setPending({
                type: 'text',
                geometry: { x: roundUnit(point.x), y: roundUnit(point.y) },
            });
            setLabel('');
            setFormError(null);

            return;
        }

        rememberDrag({ kind: 'draw', tool, origin: point, current: point });
    }

    function rememberDrag(next: Drag | null) {
        dragRef.current = next;
        setDrag(next);
    }

    function onPointerMove(event: ReactPointerEvent<HTMLDivElement>) {
        const active = dragRef.current;

        if (!active) {
            return;
        }

        rememberDrag({ ...active, current: pointFrom(event) });
    }

    function onPointerUp(event: ReactPointerEvent<HTMLDivElement>) {
        const active = dragRef.current;
        rememberDrag(null);

        if (!active) {
            return;
        }

        try {
            if (event.currentTarget.hasPointerCapture(event.pointerId)) {
                event.currentTarget.releasePointerCapture(event.pointerId);
            }
        } catch {
            // Nothing to release when the pointer was never captured.
        }

        const point = pointFrom(event);

        if (active.kind === 'move') {
            const moved = Math.hypot(
                (point.x - active.origin.x) * size.w,
                (point.y - active.origin.y) * size.h,
            );
            const next = translateGeometry(
                active.type,
                active.geometry,
                active.origin,
                point,
            );

            if (moved >= 4 && !sameGeometry(active.geometry, next)) {
                save(active.id, { geometry: next });
            }

            return;
        }

        const draft = draftFromDrag(active.tool, active.origin, point);

        if (draft) {
            setPending(draft);
            setLabel('');
            setFormError(null);
        }
    }

    function addIssue(event: FormEvent) {
        event.preventDefault();

        if (!pending) {
            return;
        }

        const name = label.trim();

        if (name === '') {
            setFormError('Name this issue before adding it.');

            return;
        }

        router.post(
            store.url(ids),
            {
                type: pending.type,
                label: name,
                geometry: pending.geometry,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => {
                    setPending(null);
                    setLabel('');
                    setFormError(null);
                },
                onError: (errors) => setFormError(errorMessage(errors)),
            },
        );
    }

    function save(
        markId: number,
        data: {
            label?: string;
            completed?: boolean;
            geometry?: CardPhotoMark['geometry'];
        },
    ) {
        router.patch(update.url([...ids, markId]), data, {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => setFormError(errorMessage(errors)),
        });
    }

    function commitRename(mark: CardPhotoMark) {
        const next = editingLabel.trim();
        setEditingId(null);

        if (next === '' || next === mark.label) {
            return;
        }

        save(mark.id, { label: next });
    }

    const preview =
        drag?.kind === 'draw'
            ? draftFromDrag(drag.tool, drag.origin, drag.current)
            : null;
    const cursor = pending
        ? 'cursor-default'
        : tool === 'text'
          ? 'cursor-text'
          : 'cursor-crosshair';
    const fitted =
        ratio !== null && slot.w > 0 && slot.h > 0
            ? fitInside(slot.w, slot.h, ratio)
            : null;

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3 pr-8">
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onBack}
                >
                    <ArrowLeft /> All photos
                </Button>
                <ToggleGroup
                    type="single"
                    variant="outline"
                    size="sm"
                    value={tool}
                    onValueChange={(value) => {
                        if (
                            value === 'circle' ||
                            value === 'arrow' ||
                            value === 'text'
                        ) {
                            setTool(value);
                        }
                    }}
                    disabled={saving || pending !== null}
                    aria-label="Markup tools"
                >
                    <ToggleGroupItem value="circle" aria-label="Circle">
                        <Circle /> Circle
                    </ToggleGroupItem>
                    <ToggleGroupItem value="arrow" aria-label="Arrow">
                        <ArrowRight /> Arrow
                    </ToggleGroupItem>
                    <ToggleGroupItem value="text" aria-label="Text">
                        <Type /> Text
                    </ToggleGroupItem>
                </ToggleGroup>
            </div>

            <div className="grid min-h-0 flex-1 grid-rows-[minmax(0,1fr)_auto] gap-4 lg:grid-cols-[minmax(0,1fr)_17rem] lg:grid-rows-1">
                <div className="flex min-h-0 flex-col gap-2">
                    <p className="text-muted-foreground shrink-0 text-sm">
                        {hints[tool]}
                    </p>
                    <div
                        ref={slotRef}
                        className="flex min-h-0 flex-1 items-center justify-center"
                    >
                        <div
                            ref={frameRef}
                            className="bg-muted relative overflow-hidden rounded-lg border"
                            style={
                                fitted
                                    ? {
                                          width: fitted.width,
                                          height: fitted.height,
                                      }
                                    : { width: '100%', height: '100%' }
                            }
                        >
                            <img
                                src={photo.url}
                                alt=""
                                className="size-full object-fill"
                                draggable={false}
                                onLoad={(event) => {
                                    const image = event.currentTarget;

                                    if (
                                        image.naturalWidth > 0 &&
                                        image.naturalHeight > 0
                                    ) {
                                        setRatio(
                                            image.naturalWidth /
                                                image.naturalHeight,
                                        );
                                    }
                                }}
                            />
                            {ratio ? (
                                <div
                                    className={cn(
                                        'absolute inset-0 touch-none select-none',
                                        cursor,
                                    )}
                                    role="application"
                                    aria-label={`Mark issues on ${photo.name}`}
                                    onPointerDown={onPointerDown}
                                    onPointerMove={onPointerMove}
                                    onPointerUp={onPointerUp}
                                    onPointerCancel={() => rememberDrag(null)}
                                >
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
                                                    geometry={shownGeometry(
                                                        mark,
                                                    )}
                                                    completed={mark.completed}
                                                    selected={
                                                        mark.id === selectedId
                                                    }
                                                    size={size}
                                                />
                                            ))}
                                            {preview ? (
                                                <MarkShape
                                                    type={preview.type}
                                                    geometry={preview.geometry}
                                                    completed={false}
                                                    selected={false}
                                                    dashed
                                                    size={size}
                                                />
                                            ) : null}
                                            {pending ? (
                                                <MarkShape
                                                    type={pending.type}
                                                    geometry={pending.geometry}
                                                    completed={false}
                                                    selected
                                                    dashed
                                                    size={size}
                                                />
                                            ) : null}
                                        </svg>
                                    ) : null}
                                    {marks.map((mark) => (
                                        <MarkLabel
                                            key={mark.id}
                                            type={mark.type}
                                            geometry={shownGeometry(mark)}
                                            label={mark.label}
                                            completed={mark.completed}
                                            selected={mark.id === selectedId}
                                        />
                                    ))}
                                    {pending && label.trim() !== '' ? (
                                        <MarkLabel
                                            type={pending.type}
                                            geometry={pending.geometry}
                                            label={label.trim()}
                                            completed={false}
                                            selected
                                        />
                                    ) : null}
                                </div>
                            ) : null}
                        </div>
                    </div>
                </div>

                <aside className="max-h-40 space-y-3 overflow-y-auto lg:max-h-none">
                    <div className="flex items-baseline justify-between gap-2">
                        <h3 className="text-sm font-medium">Issues</h3>
                        {marks.length > 0 ? (
                            <p className="text-muted-foreground text-xs">
                                {completedCount} of {marks.length} complete
                            </p>
                        ) : null}
                    </div>

                    {pending ? (
                        <form className="space-y-3" onSubmit={addIssue}>
                            <FormField
                                id={nameId}
                                label="Issue name"
                                error={formError ?? undefined}
                                hint="For example, Dent 1."
                            >
                                <Input
                                    ref={nameRef}
                                    id={nameId}
                                    value={label}
                                    maxLength={120}
                                    placeholder="Dent 1"
                                    autoComplete="off"
                                    disabled={saving}
                                    onChange={(event) =>
                                        setLabel(event.target.value)
                                    }
                                />
                            </FormField>
                            <div className="flex gap-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={saving}
                                >
                                    Add issue
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    disabled={saving}
                                    onClick={() => {
                                        setPending(null);
                                        setLabel('');
                                        setFormError(null);
                                    }}
                                >
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    ) : (
                        <p className="text-muted-foreground text-sm">
                            {marks.length === 0
                                ? 'No issues on this photo yet.'
                                : 'Check an issue off when the work is done. Drag a mark to reposition it.'}
                        </p>
                    )}

                    {!pending && formError ? (
                        <p className="text-destructive text-sm">{formError}</p>
                    ) : null}

                    <ul className="space-y-1">
                        {marks.map((mark) => {
                            const editing = editingId === mark.id;

                            return (
                                <li
                                    key={mark.id}
                                    className={cn(
                                        'flex items-center gap-2 rounded-md border px-2 py-1.5',
                                        mark.id === selectedId && 'border-ring',
                                    )}
                                >
                                    <Checkbox
                                        checked={mark.completed}
                                        disabled={saving}
                                        aria-label={
                                            mark.completed
                                                ? `Mark ${mark.label} incomplete`
                                                : `Mark ${mark.label} complete`
                                        }
                                        onCheckedChange={(checked) => {
                                            if (checked === 'indeterminate') {
                                                return;
                                            }

                                            save(mark.id, {
                                                completed: checked,
                                            });
                                        }}
                                    />
                                    {editing ? (
                                        <Input
                                            value={editingLabel}
                                            maxLength={120}
                                            aria-label={`Rename ${mark.label}`}
                                            autoFocus
                                            className="h-8"
                                            onChange={(event) =>
                                                setEditingLabel(
                                                    event.target.value,
                                                )
                                            }
                                            onBlur={() => commitRename(mark)}
                                            onKeyDown={(event) => {
                                                if (event.key === 'Enter') {
                                                    event.currentTarget.blur();
                                                }
                                            }}
                                        />
                                    ) : (
                                        <button
                                            type="button"
                                            className={cn(
                                                'min-w-0 flex-1 truncate text-left text-sm',
                                                mark.completed &&
                                                    'text-muted-foreground line-through',
                                            )}
                                            onClick={() => {
                                                setSelectedId(mark.id);
                                                setEditingId(mark.id);
                                                setEditingLabel(mark.label);
                                            }}
                                        >
                                            {mark.label}
                                        </button>
                                    )}
                                    <span className="text-muted-foreground shrink-0 text-xs">
                                        {mark.type}
                                    </span>
                                    <button
                                        type="button"
                                        className="text-destructive hover:bg-destructive/10 rounded-md p-1"
                                        aria-label={`Remove ${mark.label}`}
                                        disabled={saving}
                                        onClick={() => {
                                            router.delete(
                                                destroy.url([...ids, mark.id]),
                                                {
                                                    preserveScroll: true,
                                                    preserveState: true,
                                                },
                                            );
                                        }}
                                    >
                                        <Trash2 className="size-3.5" />
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </aside>
            </div>
        </div>
    );
}

function fitInside(
    maxWidth: number,
    maxHeight: number,
    ratio: number,
): { width: number; height: number } {
    const width = Math.min(maxWidth, maxHeight * ratio);

    return { width, height: width / ratio };
}

function draftFromDrag(
    tool: 'circle' | 'arrow',
    origin: Point,
    current: Point,
): Draft | null {
    if (tool === 'circle') {
        const geometry = boxFromPoints(origin, current);

        return boxIsVisible(geometry) ? { type: 'circle', geometry } : null;
    }

    const geometry = arrowFromPoints(origin, current);

    return arrowIsVisible(geometry) ? { type: 'arrow', geometry } : null;
}

function translateGeometry(
    type: CardPhotoMark['type'],
    geometry: CardPhotoMark['geometry'],
    origin: Point,
    current: Point,
): CardPhotoMark['geometry'] {
    const dx = current.x - origin.x;
    const dy = current.y - origin.y;

    if (type === 'circle' && 'width' in geometry) {
        return {
            x: roundUnit(
                Math.min(Math.max(0, geometry.x + dx), 1 - geometry.width),
            ),
            y: roundUnit(
                Math.min(Math.max(0, geometry.y + dy), 1 - geometry.height),
            ),
            width: geometry.width,
            height: geometry.height,
        };
    }

    if (type === 'arrow' && 'x1' in geometry) {
        let x1 = geometry.x1 + dx;
        let y1 = geometry.y1 + dy;
        let x2 = geometry.x2 + dx;
        let y2 = geometry.y2 + dy;
        const minX = Math.min(x1, x2);
        const maxX = Math.max(x1, x2);
        const minY = Math.min(y1, y2);
        const maxY = Math.max(y1, y2);

        if (minX < 0) {
            x1 -= minX;
            x2 -= minX;
        }

        if (maxX > 1) {
            x1 -= maxX - 1;
            x2 -= maxX - 1;
        }

        if (minY < 0) {
            y1 -= minY;
            y2 -= minY;
        }

        if (maxY > 1) {
            y1 -= maxY - 1;
            y2 -= maxY - 1;
        }

        return {
            x1: roundUnit(x1),
            y1: roundUnit(y1),
            x2: roundUnit(x2),
            y2: roundUnit(y2),
        };
    }

    if ('x' in geometry && !('width' in geometry) && !('x1' in geometry)) {
        return {
            x: roundUnit(geometry.x + dx),
            y: roundUnit(geometry.y + dy),
        };
    }

    return geometry;
}

function hitsMark(
    point: Point,
    mark: CardPhotoMark,
    size: { w: number; h: number },
): boolean {
    const px = point.x * size.w;
    const py = point.y * size.h;
    const label = labelHitBox(mark, size);
    const onLabel =
        px >= label.left &&
        px <= label.left + label.width &&
        py >= label.top &&
        py <= label.top + label.height;

    if (onLabel) {
        return true;
    }

    if (mark.type === 'circle') {
        return pointInEllipse(point, mark.geometry);
    }

    if (mark.type === 'arrow') {
        return distanceToSegment(point, mark.geometry, size) <= 12;
    }

    return false;
}

function labelHitBox(
    mark: CardPhotoMark,
    size: { w: number; h: number },
): { left: number; top: number; width: number; height: number } {
    const width = Math.max(48, mark.label.length * 7 + 16);
    const height = 22;

    if (mark.type === 'circle') {
        return {
            left:
                (mark.geometry.x + mark.geometry.width / 2) * size.w -
                width / 2,
            top:
                mark.geometry.y * size.h -
                (mark.geometry.y < 0.06 ? 0 : height),
            width,
            height,
        };
    }

    if (mark.type === 'arrow') {
        return {
            left: mark.geometry.x2 * size.w - width / 2,
            top: mark.geometry.y2 * size.h - height - 8,
            width,
            height,
        };
    }

    return {
        left: mark.geometry.x * size.w,
        top: mark.geometry.y * size.h,
        width,
        height,
    };
}

function pointInEllipse(point: Point, box: CircleGeometry): boolean {
    const rx = box.width / 2;
    const ry = box.height / 2;

    if (rx === 0 || ry === 0) {
        return false;
    }

    const nx = (point.x - (box.x + rx)) / rx;
    const ny = (point.y - (box.y + ry)) / ry;

    return nx * nx + ny * ny <= 1.2;
}

function distanceToSegment(
    point: Point,
    arrow: ArrowGeometry,
    size: { w: number; h: number },
): number {
    const px = point.x * size.w;
    const py = point.y * size.h;
    const x1 = arrow.x1 * size.w;
    const y1 = arrow.y1 * size.h;
    const x2 = arrow.x2 * size.w;
    const y2 = arrow.y2 * size.h;
    const dx = x2 - x1;
    const dy = y2 - y1;
    const lengthSq = dx * dx + dy * dy;
    const t =
        lengthSq === 0
            ? 0
            : Math.max(
                  0,
                  Math.min(1, ((px - x1) * dx + (py - y1) * dy) / lengthSq),
              );

    return Math.hypot(px - (x1 + t * dx), py - (y1 + t * dy));
}

function boxFromPoints(origin: Point, current: Point): CircleGeometry {
    const x = Math.min(origin.x, current.x);
    const y = Math.min(origin.y, current.y);
    let width = Math.abs(origin.x - current.x);
    let height = Math.abs(origin.y - current.y);

    if (x + width > 1) {
        width = 1 - x;
    }

    if (y + height > 1) {
        height = 1 - y;
    }

    return {
        x: roundUnit(x),
        y: roundUnit(y),
        width: roundUnit(width),
        height: roundUnit(height),
    };
}

function arrowFromPoints(origin: Point, current: Point): ArrowGeometry {
    return {
        x1: roundUnit(origin.x),
        y1: roundUnit(origin.y),
        x2: roundUnit(current.x),
        y2: roundUnit(current.y),
    };
}

function boxIsVisible(box: CircleGeometry): boolean {
    return box.width >= 0.01 && box.height >= 0.01;
}

function arrowIsVisible(arrow: ArrowGeometry): boolean {
    return Math.hypot(arrow.x2 - arrow.x1, arrow.y2 - arrow.y1) >= 0.02;
}

function sameGeometry(
    left: CardPhotoMark['geometry'],
    right: CardPhotoMark['geometry'],
): boolean {
    return JSON.stringify(left) === JSON.stringify(right);
}

function clamp01(value: number): number {
    return Math.min(1, Math.max(0, value));
}

function roundUnit(value: number): number {
    return Math.round(clamp01(value) * 10000) / 10000;
}

function errorMessage(errors: object): string {
    const bag = errors as Record<string, string>;

    return (
        bag.label ?? bag.geometry ?? bag.type ?? 'Could not save that issue.'
    );
}
