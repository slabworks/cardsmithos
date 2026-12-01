import { Link } from '@inertiajs/react';
import { ArrowRight, Camera } from 'lucide-react';
import { useState } from 'react';
import PhotoUpload from '@/components/submissions/photo-upload';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { edit } from '@/routes/submissions/cards';
import { store } from '@/routes/submissions/cards/photos';
import type { Card } from '@/types';

export default function QuickCardPhotos({
    slug,
    submissionId,
    card,
}: {
    slug: string;
    submissionId: number;
    card: Card;
}) {
    const [open, setOpen] = useState(false);
    const [uploading, setUploading] = useState(false);
    const path: [string, number, number] = [slug, submissionId, card.id];

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!uploading) setOpen(next);
            }}
        >
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label={`Add photos to ${card.name}`}
                >
                    <Camera /> Photos
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Photos for {card.name}</DialogTitle>
                    <DialogDescription>
                        These photos are visible to your shop team.
                    </DialogDescription>
                </DialogHeader>
                <PhotoUpload
                    action={store.url(path)}
                    onUploadingChange={setUploading}
                />
                {card.photos.length > 0 && (
                    <div
                        className="flex gap-2 overflow-x-auto"
                        aria-label="Private photos"
                    >
                        {card.photos.slice(-6).map((photo) => (
                            <img
                                key={photo.id}
                                src={photo.thumbUrl ?? photo.url}
                                alt={photo.name}
                                className="bg-muted size-16 shrink-0 rounded-md border object-contain"
                            />
                        ))}
                    </div>
                )}
                <DialogFooter>
                    {!uploading && (
                        <Button variant="outline" asChild>
                            <Link href={edit.url(path) + '#photos'}>
                                Manage all photos <ArrowRight />
                            </Link>
                        </Button>
                    )}
                    <Button disabled={uploading} onClick={() => setOpen(false)}>
                        Done
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
