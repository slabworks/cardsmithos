import { Trash2 } from 'lucide-react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import PhotoUpload from '@/components/submissions/photo-upload';
import { destroy, store } from '@/routes/submissions/cards/photos';
import type { Card, CardPhoto } from '@/types';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    onUploadingChange: (uploading: boolean) => void;
    onAnnotate: (photo: CardPhoto) => void;
};

export default function CardPhotos({
    slug,
    submissionId,
    card,
    onUploadingChange,
    onAnnotate,
}: Props) {
    return (
        <div className="space-y-4">
            <p className="text-muted-foreground text-sm">
                Internal reference photos. Click a photo to circle a dent, point
                at it, or add a label. Customers cannot see these.
            </p>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {card.photos.map((photo) => (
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
                        <MarkCount photo={photo} />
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
                                aria-label={`Remove ${photo.name}`}
                                className="bg-background/90 text-destructive hover:bg-background focus-visible:ring-ring absolute top-2 right-2 rounded-md border p-2 focus-visible:ring-2"
                            >
                                <Trash2 className="size-3.5" />
                            </button>
                        </ConfirmDeleteDialog>
                    </div>
                ))}
            </div>
            <PhotoUpload
                action={store.url([slug, submissionId, card.id])}
                onUploadingChange={onUploadingChange}
            />
        </div>
    );
}

function MarkCount({ photo }: { photo: CardPhoto }) {
    const marks = photo.marks ?? [];

    if (marks.length === 0) {
        return null;
    }

    const open = marks.filter((mark) => !mark.completed).length;

    return (
        <span className="bg-background/90 pointer-events-none absolute top-2 left-2 rounded-md border px-1.5 py-0.5 text-xs">
            {open === 0 ? 'Done' : `${open} open`}
        </span>
    );
}
