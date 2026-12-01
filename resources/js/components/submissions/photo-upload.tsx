import { useForm } from '@inertiajs/react';
import { Camera, ImagePlus, Upload, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { cn } from '@/lib/utils';
import type { Option } from '@/types';

type QueuedPhoto = { file: File; uploadId: string };

type Props = {
    action: string;
    kinds?: Option[];
    onUploadingChange: (uploading: boolean) => void;
};

const maxBatchSize = 10;
const maxFileBytes = 10 * 1024 * 1024;
const accept = 'image/jpeg,image/png,image/webp,image/heic,.heic';

function queuePhoto(file: File): QueuedPhoto {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    const uploadId = Array.from(bytes, (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
    return { file, uploadId };
}

export default function PhotoUpload({
    action,
    kinds,
    onUploadingChange,
}: Props) {
    const input = useRef<HTMLInputElement>(null);
    const camera = useRef<HTMLInputElement>(null);
    const id = useId();
    const [dragging, setDragging] = useState(false);
    const [requestError, setRequestError] = useState('');
    const form = useForm<{ photos: QueuedPhoto[]; kind: string }>({
        photos: [],
        kind: kinds?.[0]?.value ?? '',
    });

    const files = form.data.photos;
    const invalidBatch =
        files.length > maxBatchSize ||
        files.some(({ file }) => file.size > maxFileBytes);

    function upload() {
        setRequestError('');
        form.clearErrors();
        form.transform(({ photos, kind }) => ({
            kind,
            photos: photos.map((photo) => photo.file),
            upload_ids: photos.map((photo) => photo.uploadId),
        }));
        form.post(action, {
            preserveScroll: true,
            onStart: () => onUploadingChange(true),
            onSuccess: () => form.setData('photos', []),
            onFinish: () => onUploadingChange(false),
            onNetworkError: () => {
                setRequestError(
                    'Connection interrupted. Retry to finish uploading these photos.',
                );
                return false;
            },
            onHttpException: (response) => {
                setRequestError(
                    response.status === 413
                        ? 'This upload exceeds the server limit. Remove some photos and try again.'
                        : 'The upload could not be confirmed. Retry to finish uploading these photos.',
                );
                return false;
            },
        });
    }

    function addFiles(selected: File[]) {
        if (form.processing || selected.length === 0) return;
        const next = [...files, ...selected.map(queuePhoto)];
        form.setData('photos', next);
        form.clearErrors();
        setRequestError('');
        if (
            !kinds &&
            files.length === 0 &&
            next.length <= maxBatchSize &&
            next.every(({ file }) => file.size <= maxFileBytes)
        ) {
            upload();
        }
    }

    function readInput(element: HTMLInputElement) {
        addFiles(Array.from(element.files ?? []));
        element.value = '';
    }

    return (
        <form
            className={cn(
                'space-y-3 rounded-xl border border-dashed p-4',
                dragging && 'border-primary bg-accent',
            )}
            onSubmit={(event) => {
                event.preventDefault();
                if (files.length && !invalidBatch && !form.processing) upload();
            }}
            onDragOver={(event) => {
                if (!event.dataTransfer.types.includes('Files')) return;
                event.preventDefault();
                event.dataTransfer.dropEffect = form.processing
                    ? 'none'
                    : 'copy';
                setDragging(!form.processing);
            }}
            onDragLeave={(event) => {
                if (
                    !event.currentTarget.contains(
                        event.relatedTarget as Node | null,
                    )
                )
                    setDragging(false);
            }}
            onDrop={(event) => {
                event.preventDefault();
                setDragging(false);
                addFiles(Array.from(event.dataTransfer.files));
            }}
            onPaste={(event) => {
                if (!event.clipboardData.files.length) return;
                event.preventDefault();
                addFiles(Array.from(event.clipboardData.files));
            }}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="space-y-1">
                    <h3 className="text-sm font-semibold">
                        {kinds ? 'Add portal photos' : 'Add private photos'}
                    </h3>
                    <p
                        id={`${id}-help`}
                        className="text-muted-foreground max-w-sm text-xs"
                    >
                        {kinds
                            ? 'Choose, drop or paste images, then review before sharing.'
                            : 'Choose, drop or paste images to upload to this card.'}{' '}
                        Up to 10 JPG, PNG, WebP or HEIC files, 10 MB each.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <input
                        ref={input}
                        type="file"
                        accept={accept}
                        aria-label="Choose photos"
                        multiple
                        hidden
                        disabled={form.processing}
                        onChange={(event) => readInput(event.currentTarget)}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        disabled={form.processing}
                        aria-describedby={`${id}-help`}
                        onClick={() => input.current?.click()}
                    >
                        <ImagePlus /> Choose photos
                    </Button>
                    <input
                        ref={camera}
                        type="file"
                        accept="image/*"
                        capture="environment"
                        aria-label="Camera photo"
                        hidden
                        disabled={form.processing}
                        onChange={(event) => readInput(event.currentTarget)}
                    />
                    <Button
                        type="button"
                        variant="outline"
                        className="hidden pointer-coarse:inline-flex"
                        disabled={form.processing}
                        onClick={() => camera.current?.click()}
                    >
                        <Camera /> Take photo
                    </Button>
                </div>
            </div>
            {files.length > 0 && (
                <>
                    <ul className="flex flex-wrap gap-2">
                        {files.map(({ file, uploadId }, index) => (
                            <li
                                key={uploadId}
                                className="relative flex w-28 flex-col gap-1 rounded-lg border p-1.5"
                            >
                                <PhotoPreview file={file} />
                                <span
                                    className="truncate text-xs"
                                    title={file.name}
                                >
                                    {file.name}
                                </span>
                                {!form.processing && (
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="icon"
                                        className="absolute top-1 right-1 size-6"
                                        aria-label={`Remove ${file.name} from upload`}
                                        onClick={() => {
                                            form.setData(
                                                'photos',
                                                files.filter(
                                                    (_, position) =>
                                                        position !== index,
                                                ),
                                            );
                                            form.clearErrors();
                                            setRequestError('');
                                        }}
                                    >
                                        <X />
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                    {kinds && (
                        <div className="space-y-1">
                            <label
                                htmlFor={`${id}-kind`}
                                className="text-sm font-medium"
                            >
                                Photo type
                            </label>
                            <NativeSelect
                                id={`${id}-kind`}
                                value={form.data.kind}
                                disabled={form.processing}
                                onChange={(event) =>
                                    form.setData('kind', event.target.value)
                                }
                            >
                                {kinds.map((kind) => (
                                    <option key={kind.value} value={kind.value}>
                                        {kind.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    {files.length > maxBatchSize && (
                        <p role="alert" className="text-destructive text-sm">
                            Remove {files.length - maxBatchSize} to upload this
                            batch.
                        </p>
                    )}
                    {files
                        .filter(({ file }) => file.size > maxFileBytes)
                        .map(({ file, uploadId }) => (
                            <p
                                key={uploadId}
                                role="alert"
                                className="text-destructive text-sm"
                            >
                                {file.name} exceeds 10 MB. Remove it to
                                continue.
                            </p>
                        ))}
                    {form.processing ? (
                        <div role="status" className="space-y-1 text-sm">
                            {form.progress?.percentage === 100
                                ? 'Saving photos…'
                                : `Uploading photos… ${form.progress?.percentage ?? 0}%`}
                            <progress
                                aria-label="Photo upload progress"
                                className="block w-full"
                                value={form.progress?.percentage}
                                max={100}
                            />
                        </div>
                    ) : (
                        <Button type="submit" disabled={invalidBatch}>
                            <Upload />{' '}
                            {kinds
                                ? 'Share on customer portal'
                                : 'Upload private photos'}
                        </Button>
                    )}
                </>
            )}
            {Object.entries(form.errors).map(([field, message]) => (
                <p
                    key={field}
                    role="alert"
                    className="text-destructive text-sm"
                >
                    {message}
                </p>
            ))}
            {requestError && (
                <p role="alert" className="text-destructive text-sm">
                    {requestError}
                </p>
            )}
            {form.recentlySuccessful && files.length === 0 && (
                <p role="status" className="text-sm">
                    {kinds
                        ? 'Photos shared on the customer portal.'
                        : 'Private photos added.'}
                </p>
            )}
        </form>
    );
}

function PhotoPreview({ file }: { file: File }) {
    const [url, setUrl] = useState<string>();
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        const preview = URL.createObjectURL(file);
        setUrl(preview);
        setFailed(false);
        return () => URL.revokeObjectURL(preview);
    }, [file]);

    return failed ? (
        <div className="bg-muted text-muted-foreground flex h-16 items-center justify-center rounded text-xs">
            No preview
        </div>
    ) : (
        <img
            src={url}
            alt=""
            className="bg-muted h-16 w-full rounded object-contain"
            onError={() => setFailed(true)}
        />
    );
}
