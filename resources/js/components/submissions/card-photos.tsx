import { Trash2 } from 'lucide-react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import PhotoUpload from '@/components/submissions/photo-upload';
import { destroy, store } from '@/routes/submissions/cards/photos';
import type { Card } from '@/types';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    onUploadingChange: (uploading: boolean) => void;
};

export default function CardPhotos({
    slug,
    submissionId,
    card,
    onUploadingChange,
}: Props) {
    return (
        <div className="space-y-4">
            <p className="text-muted-foreground text-sm">
                Internal reference photos for your team. Customers cannot see
                these.
            </p>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {card.photos.map((photo) => (
                    <div
                        key={photo.id}
                        className="relative aspect-square overflow-hidden rounded-lg border"
                    >
                        <a
                            href={photo.url}
                            target="_blank"
                            rel="noreferrer"
                            className="block size-full"
                        >
                            <img
                                src={photo.url}
                                alt={photo.name}
                                className="size-full object-contain"
                                loading="lazy"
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
