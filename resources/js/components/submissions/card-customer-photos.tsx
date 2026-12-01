import { Trash2 } from 'lucide-react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import PhotoUpload from '@/components/submissions/photo-upload';
import { destroy, store } from '@/routes/submissions/cards/customer-photos';
import type { Card, CardPhoto, Option } from '@/types';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    onUploadingChange: (uploading: boolean) => void;
    kinds: Option[];
    onAnnotate: (photo: CardPhoto) => void;
};

export default function CardCustomerPhotos({
    slug,
    submissionId,
    card,
    kinds,
    onUploadingChange,
    onAnnotate,
}: Props) {
    const photos = card.customerUpdate.photos;

    return (
        <div className="space-y-4">
            <p className="text-muted-foreground text-sm">
                These photos are shared on the customer portal. Click one to
                mark an issue. Those marks appear on the portal too.
            </p>
            <PhotoUpload
                action={store.url([slug, submissionId, card.id])}
                kinds={kinds}
                onUploadingChange={onUploadingChange}
            />
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {photos.map((photo) => (
                    <div
                        key={photo.id}
                        className="relative aspect-square overflow-hidden rounded-lg border"
                    >
                        <button
                            type="button"
                            className="block size-full"
                            aria-label={`Mark issues on ${photo.name}`}
                            onClick={() => onAnnotate(photo)}
                        >
                            <img
                                src={photo.thumbUrl ?? photo.url}
                                alt=""
                                className="size-full object-contain"
                                loading="lazy"
                            />
                        </button>
                        <OpenMarkCount photo={photo} />
                        <span className="bg-background/90 pointer-events-none absolute inset-x-0 bottom-0 truncate px-2 py-1 text-xs">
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
                                aria-label={`Remove ${photo.name} from portal`}
                                className="bg-background/90 text-destructive hover:bg-background focus-visible:ring-ring absolute top-2 right-2 rounded-md border p-2 focus-visible:ring-2"
                            >
                                <Trash2 className="size-3.5" />
                            </button>
                        </ConfirmDeleteDialog>
                    </div>
                ))}
            </div>
        </div>
    );
}

function OpenMarkCount({ photo }: { photo: CardPhoto }) {
    const open = (photo.marks ?? []).filter((mark) => !mark.completed).length;

    if (open === 0) {
        return null;
    }

    return (
        <span className="bg-background/90 pointer-events-none absolute top-2 left-2 rounded-md border px-1.5 py-0.5 text-xs">
            {open} open
        </span>
    );
}
