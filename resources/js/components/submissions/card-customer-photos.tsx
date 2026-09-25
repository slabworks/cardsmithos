import { Trash2 } from 'lucide-react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import PhotoUpload from '@/components/submissions/photo-upload';
import { destroy, store } from '@/routes/submissions/cards/customer-photos';
import type { Card, Option } from '@/types';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    onUploadingChange: (uploading: boolean) => void;
    kinds: Option[];
};

export default function CardCustomerPhotos({
    slug,
    submissionId,
    card,
    kinds,
    onUploadingChange,
}: Props) {
    const photos = card.customerUpdate.photos;

    return (
        <div className="space-y-4">
            <p className="text-muted-foreground text-sm">
                These photos are shared on the customer portal. Choose a photo
                type for each batch.
            </p>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {photos.map((photo) => (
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
                        <span className="bg-background/90 absolute inset-x-0 bottom-0 truncate px-2 py-1 text-xs">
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
            <PhotoUpload
                action={store.url([slug, submissionId, card.id])}
                kinds={kinds}
                onUploadingChange={onUploadingChange}
            />
        </div>
    );
}
