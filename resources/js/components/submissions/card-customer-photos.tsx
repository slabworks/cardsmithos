import { Form } from '@inertiajs/react';
import { ImagePlus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { destroy, store } from '@/routes/submissions/cards/customer-photos';
import type { Card, Option } from '@/types';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    kinds: Option[];
};

export default function CardCustomerPhotos({
    slug,
    submissionId,
    card,
    kinds,
}: Props) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [kind, setKind] = useState(kinds[0]?.value ?? 'pending');
    const photos = card.customerUpdate.photos;

    return (
        <div className="space-y-3 border-t pt-4">
            <div className="space-y-1">
                <h3 className="text-sm font-medium">Portal photos</h3>
                <p className="text-muted-foreground text-xs">
                    These photos appear on the customer portal. Shop photos stay
                    on the card row.
                </p>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                {photos.map((photo) => (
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
                        <span className="bg-background/90 absolute inset-x-0 bottom-0 truncate px-0.5 text-[10px] leading-4">
                            {photo.kindLabel}
                        </span>
                        <ConfirmDeleteDialog
                            form={destroy.form([
                                slug,
                                submissionId,
                                card.id,
                                photo.id,
                            ])}
                            title="Remove portal photo?"
                            description="The file will be deleted from storage."
                            confirmLabel="Remove"
                        >
                            <button
                                type="button"
                                aria-label="Remove portal photo"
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
                        <div className="flex items-end gap-2">
                            <input type="hidden" name="kind" value={kind} />
                            <input
                                ref={inputRef}
                                type="file"
                                name="photos[]"
                                accept="image/jpeg,image/png,image/webp,image/heic"
                                multiple
                                className="hidden"
                                onChange={() => submit()}
                            />
                            <NativeSelect
                                aria-label="Photo type"
                                value={kind}
                                onChange={(event) =>
                                    setKind(event.target.value)
                                }
                                className="h-16 w-28"
                            >
                                {kinds.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </NativeSelect>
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
                            {errors.kind ||
                            errors.photos ||
                            errors['photos.0'] ? (
                                <p className="text-destructive text-xs">
                                    {errors.kind ??
                                        errors.photos ??
                                        errors['photos.0']}
                                </p>
                            ) : null}
                        </div>
                    )}
                </Form>
            </div>
        </div>
    );
}
