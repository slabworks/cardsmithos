import { useEffect, useId, useState } from 'react';
import FormField from '@/components/form-field';
import CardPhotoMarkOverlay from '@/components/submissions/card-photo-mark-overlay';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { CardPhotoMark } from '@/types';

type Pin = { x: number; y: number; label: string };

export function InquiryAnnotatedPhoto({
    url,
    name,
    pins,
}: {
    url: string;
    name: string;
    pins: Pin[];
}) {
    const marks: CardPhotoMark[] = pins.map((pin, index) => ({
        id: index,
        type: 'text',
        label: `${index + 1}. ${pin.label}`,
        geometry: { x: pin.x, y: pin.y },
        completed: false,
    }));
    return (
        <div className="relative inline-block max-w-full overflow-hidden rounded-lg border">
            <img src={url} alt={name} className="max-h-[32rem] max-w-full" />
            {marks.length > 0 ? <CardPhotoMarkOverlay marks={marks} /> : null}
        </div>
    );
}

function PhotoEditor({
    file,
    prefix,
    index,
}: {
    file: File;
    prefix: string;
    index: number;
}) {
    const id = useId();
    const [url, setUrl] = useState('');
    const [pins, setPins] = useState<Pin[]>([]);
    useEffect(() => {
        const next = URL.createObjectURL(file);
        setUrl(next);
        return () => URL.revokeObjectURL(next);
    }, [file]);

    function changePin(pinIndex: number, update: Partial<Pin>) {
        setPins((current) =>
            current.map((pin, position) =>
                position === pinIndex ? { ...pin, ...update } : pin,
            ),
        );
    }

    return (
        <div className="space-y-3 rounded-lg border p-3">
            <p className="text-sm font-medium">
                Photo {index + 1}: {file.name}
            </p>
            <p className="text-muted-foreground text-sm">
                Tap the damage to add a pin, then describe it below. Keyboard
                users can press the photo button to place a pin in the centre
                and adjust its position.
            </p>
            <button
                type="button"
                disabled={pins.length >= 30}
                aria-label={`Place damage pin on photo ${index + 1}`}
                className="block max-w-full cursor-crosshair text-left"
                onClick={(event) => {
                    const bounds = event.currentTarget.getBoundingClientRect();
                    const point =
                        event.detail === 0
                            ? { x: 0.5, y: 0.5 }
                            : {
                                  x: Math.min(
                                      1,
                                      Math.max(
                                          0,
                                          (event.clientX - bounds.left) /
                                              bounds.width,
                                      ),
                                  ),
                                  y: Math.min(
                                      1,
                                      Math.max(
                                          0,
                                          (event.clientY - bounds.top) /
                                              bounds.height,
                                      ),
                                  ),
                              };
                    setPins((current) => [...current, { ...point, label: '' }]);
                }}
            >
                {url ? (
                    <InquiryAnnotatedPhoto
                        url={url}
                        name={`Your card, photo ${index + 1}`}
                        pins={pins.map((pin) => ({
                            ...pin,
                            label: pin.label || 'Describe damage below',
                        }))}
                    />
                ) : null}
            </button>
            <ol className="space-y-4">
                {pins.map((pin, pinIndex) => (
                    <li
                        key={pinIndex}
                        className="space-y-3 rounded-md border p-3"
                    >
                        <FormField
                            id={`${id}-${pinIndex}-label`}
                            label={`Damage pin ${pinIndex + 1}`}
                        >
                            <Input
                                id={`${id}-${pinIndex}-label`}
                                name={`${prefix}[photo_annotations][${index}][${pinIndex}][label]`}
                                required
                                maxLength={255}
                                value={pin.label}
                                onChange={(event) =>
                                    changePin(pinIndex, {
                                        label: event.target.value,
                                    })
                                }
                                placeholder="For example: crease at the top edge"
                            />
                        </FormField>
                        <div className="grid grid-cols-2 gap-3">
                            {(['x', 'y'] as const).map((axis) => (
                                <FormField
                                    key={axis}
                                    id={`${id}-${pinIndex}-${axis}`}
                                    label={
                                        axis === 'x'
                                            ? 'Horizontal position (%)'
                                            : 'Vertical position (%)'
                                    }
                                >
                                    <Input
                                        id={`${id}-${pinIndex}-${axis}`}
                                        type="number"
                                        min={0}
                                        max={100}
                                        step={1}
                                        value={Math.round(pin[axis] * 100)}
                                        onChange={(event) =>
                                            changePin(pinIndex, {
                                                [axis]:
                                                    Math.min(
                                                        100,
                                                        Math.max(
                                                            0,
                                                            Number(
                                                                event.target
                                                                    .value,
                                                            ),
                                                        ),
                                                    ) / 100,
                                            })
                                        }
                                    />
                                    <input
                                        type="hidden"
                                        name={`${prefix}[photo_annotations][${index}][${pinIndex}][${axis}]`}
                                        value={pin[axis]}
                                    />
                                </FormField>
                            ))}
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            aria-label={`Remove damage pin ${pinIndex + 1}`}
                            onClick={() =>
                                setPins((current) =>
                                    current.filter(
                                        (_, position) => position !== pinIndex,
                                    ),
                                )
                            }
                        >
                            Remove pin
                        </Button>
                    </li>
                ))}
            </ol>
            <p role="status" className="text-muted-foreground text-xs">
                {pins.length} of 30 damage pins added. Pins are saved when you
                send your inquiry.
            </p>
        </div>
    );
}

export default function InquiryPhotoAnnotations({
    id,
    prefix,
    error,
}: {
    id: string;
    prefix: string;
    error?: string;
}) {
    const [files, setFiles] = useState<File[]>([]);
    const [selection, setSelection] = useState(0);
    return (
        <div className="space-y-4">
            <FormField
                id={id}
                label="Photos of your card (optional)"
                hint="Up to 6 JPG, PNG, or WebP images, 5 MB each. Selecting files again replaces these photos and their pins."
                error={error}
            >
                <Input
                    id={id}
                    type="file"
                    name={`${prefix}[photos][]`}
                    accept="image/jpeg,image/png,image/webp"
                    multiple
                    onChange={(event) => {
                        const selected = Array.from(event.target.files ?? []);
                        const invalid = selected.some(
                            (file) =>
                                ![
                                    'image/jpeg',
                                    'image/png',
                                    'image/webp',
                                ].includes(file.type) ||
                                file.size > 5 * 1024 * 1024,
                        );
                        event.target.setCustomValidity(
                            selected.length > 6
                                ? 'Choose no more than 6 photos.'
                                : invalid
                                  ? 'Choose JPG, PNG, or WebP images under 5 MB each.'
                                  : '',
                        );
                        setFiles(selected);
                        setSelection(selection + 1);
                    }}
                />
            </FormField>
            {files.length > 6 ? (
                <p role="alert" className="text-destructive text-sm">
                    Choose no more than 6 photos.
                </p>
            ) : null}
            {files.slice(0, 6).map((file, index) =>
                ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) &&
                file.size <= 5 * 1024 * 1024 ? (
                    <PhotoEditor
                        key={`${selection}-${index}`}
                        file={file}
                        prefix={prefix}
                        index={index}
                    />
                ) : (
                    <p
                        key={`${selection}-${index}`}
                        role="alert"
                        className="text-destructive text-sm"
                    >
                        {file.name}: choose a JPG, PNG, or WebP image under 5
                        MB.
                    </p>
                ),
            )}
        </div>
    );
}
