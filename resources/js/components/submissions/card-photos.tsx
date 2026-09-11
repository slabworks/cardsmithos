import { Form } from '@inertiajs/react';
import { ImagePlus, Trash2 } from 'lucide-react';
import { useRef } from 'react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { destroy, store } from '@/routes/submissions/cards/photos';
import type { Card } from '@/types';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
};

export default function CardPhotos({ slug, submissionId, card }: Props) {
    const inputRef = useRef<HTMLInputElement>(null);

    return (
        <div className="flex flex-wrap items-center gap-2">
            {card.photos.map((photo) => (
                <div
                    key={photo.id}
                    className="group relative size-16 overflow-hidden rounded-md border"
                >
                    <a href={photo.url} target="_blank" rel="noreferrer">
                        <img
                            src={photo.url}
                            alt={photo.name}
                            className="size-full object-cover"
                        />
                    </a>
                    <ConfirmDeleteDialog
                        form={destroy.form([
                            slug,
                            submissionId,
                            card.id,
                            photo.id,
                        ])}
                        title="Remove photo?"
                        description="The file will be deleted from storage."
                        confirmLabel="Remove"
                    >
                        <button
                            type="button"
                            aria-label="Remove photo"
                            className="bg-background/90 text-destructive absolute top-0.5 right-0.5 hidden rounded-sm p-0.5 group-hover:block"
                        >
                            <Trash2 className="size-3.5" />
                        </button>
                    </ConfirmDeleteDialog>
                </div>
            ))}

            <Form
                {...store.form([slug, submissionId, card.id])}
                options={{ preserveScroll: true }}
                onSuccess={() => {
                    if (inputRef.current) {
                        inputRef.current.value = '';
                    }
                }}
            >
                {({ processing, submit, errors }) => (
                    <>
                        <input
                            ref={inputRef}
                            type="file"
                            name="photos[]"
                            accept="image/jpeg,image/png,image/webp,image/heic"
                            multiple
                            className="hidden"
                            onChange={() => submit()}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-16 w-16 flex-col gap-1 text-xs"
                            disabled={processing}
                            onClick={() => inputRef.current?.click()}
                        >
                            {processing ? (
                                <Spinner />
                            ) : (
                                <>
                                    <ImagePlus className="size-4" />
                                    Photo
                                </>
                            )}
                        </Button>
                        {errors.photos || errors['photos.0'] ? (
                            <p className="text-destructive mt-1 text-xs">
                                {errors.photos ?? errors['photos.0']}
                            </p>
                        ) : null}
                    </>
                )}
            </Form>
        </div>
    );
}
