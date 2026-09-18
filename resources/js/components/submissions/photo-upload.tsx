import { useForm } from '@inertiajs/react';
import { ImagePlus, Upload, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import type { Option } from '@/types';

type Props = {
    action: string;
    kinds?: Option[];
    onUploadingChange: (uploading: boolean) => void;
};

export default function PhotoUpload({
    action,
    kinds,
    onUploadingChange,
}: Props) {
    const inputRef = useRef<HTMLInputElement>(null);
    const id = useId();
    const form = useForm<{ photos: File[]; kind: string }>({
        photos: [],
        kind: kinds?.[0]?.value ?? '',
    });
    const tooMany = form.data.photos.length > 10;
    const oversized = form.data.photos.some(
        (file) => file.size > 10 * 1024 * 1024,
    );

    return (
        <form
            className="space-y-4 rounded-xl border border-dashed p-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (
                    !form.data.photos.length ||
                    tooMany ||
                    oversized ||
                    form.processing
                )
                    return;
                form.post(action, {
                    preserveScroll: true,
                    onStart: () => onUploadingChange(true),
                    onFinish: () => onUploadingChange(false),
                    onSuccess: () => form.reset('photos'),
                });
            }}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="space-y-1">
                    <h3 className="text-sm font-medium">Add photos</h3>
                    <p
                        id={`${id}-help`}
                        className="text-muted-foreground text-xs"
                    >
                        Choose up to 10 photos, then review and upload. JPG,
                        PNG, WebP or HEIC. 10 MB each.
                    </p>
                </div>
                <input
                    ref={inputRef}
                    type="file"
                    aria-label="Choose photos"
                    accept="image/jpeg,image/png,image/webp,image/heic"
                    multiple
                    className="hidden"
                    disabled={form.processing}
                    onChange={(event) => {
                        const files = Array.from(event.target.files ?? []);
                        form.setData('photos', [...form.data.photos, ...files]);
                        form.clearErrors();
                        event.target.value = '';
                    }}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={form.processing}
                    aria-describedby={`${id}-help`}
                    onClick={() => inputRef.current?.click()}
                >
                    <ImagePlus />
                    Choose photos
                </Button>
            </div>
            {form.data.photos.length > 0 ? (
                <>
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        {form.data.photos.map((file, index) => (
                            <li
                                key={`${file.name}-${file.lastModified}-${index}`}
                                className="relative min-w-0 rounded-lg border p-2"
                            >
                                <PhotoPreview file={file} />
                                <p
                                    className="mt-2 truncate text-xs"
                                    title={file.name}
                                >
                                    {file.name}
                                </p>
                                <p className="text-muted-foreground text-xs">
                                    {(file.size / 1024 / 1024).toFixed(1)} MB
                                </p>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="icon"
                                    className="absolute top-1 right-1 size-7"
                                    aria-label={`Remove ${file.name} from upload`}
                                    disabled={form.processing}
                                    onClick={() => {
                                        form.setData(
                                            'photos',
                                            form.data.photos.filter(
                                                (_, position) =>
                                                    position !== index,
                                            ),
                                        );
                                        form.clearErrors();
                                    }}
                                >
                                    <X className="size-4" />
                                </Button>
                            </li>
                        ))}
                    </ul>
                    {kinds ? (
                        <div className="space-y-2">
                            <label
                                htmlFor={`${id}-kind`}
                                className="text-sm font-medium"
                            >
                                Photo type for this batch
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
                    ) : null}
                    {tooMany ? (
                        <p role="alert" className="text-destructive text-sm">
                            Upload up to 10 photos at a time. Remove{' '}
                            {form.data.photos.length - 10} to continue.
                        </p>
                    ) : null}
                    {oversized ? (
                        <p role="alert" className="text-destructive text-sm">
                            Remove photos larger than 10 MB before uploading.
                        </p>
                    ) : null}
                    {form.progress ? (
                        <progress
                            aria-label="Photo upload progress"
                            className="w-full"
                            value={form.progress.percentage}
                            max={100}
                        />
                    ) : null}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-muted-foreground text-xs">
                            {kinds
                                ? 'Visible to the customer after upload.'
                                : 'Only visible to your team.'}
                        </p>
                        <Button
                            type="submit"
                            disabled={form.processing || tooMany || oversized}
                        >
                            {form.processing ? <Spinner /> : <Upload />}
                            {form.processing
                                ? `Uploading ${form.progress?.percentage ?? 0}%`
                                : `Upload ${form.data.photos.length} photo${form.data.photos.length === 1 ? '' : 's'}`}
                        </Button>
                    </div>
                </>
            ) : null}
            {Object.entries(form.errors).map(([field, message]) => (
                <p
                    key={field}
                    role="alert"
                    className="text-destructive text-sm"
                >
                    {message}
                </p>
            ))}
            {form.recentlySuccessful ? (
                <p role="status" className="text-sm">
                    Photos uploaded.
                </p>
            ) : null}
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
        <div className="bg-muted text-muted-foreground flex h-28 items-center justify-center rounded text-xs">
            Preview unavailable
        </div>
    ) : (
        <img
            src={url}
            alt={file.name}
            className="bg-muted h-28 w-full rounded object-contain"
            onError={() => setFailed(true)}
        />
    );
}
