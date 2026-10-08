import { Images } from 'lucide-react';
import { useState } from 'react';
import CardCustomerPhotos from '@/components/submissions/card-customer-photos';
import CardPhotoAnnotator from '@/components/submissions/card-photo-annotator';
import CardPhotos from '@/components/submissions/card-photos';
import WorkspaceTabs from '@/components/submissions/workspace-tabs';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import type { Card, Option } from '@/types';

function openIssueCount(card: Card): number {
    return [...card.photos, ...card.customerUpdate.photos].reduce(
        (total, photo) =>
            total +
            (photo.marks?.filter((mark) => !mark.completed).length ?? 0),
        0,
    );
}

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    kinds: Option[];
};

export default function CardPhotoManager({
    slug,
    submissionId,
    card,
    kinds,
}: Props) {
    const [open, setOpen] = useState(false);
    const [tab, setTab] = useState('internal');
    const [annotatingId, setAnnotatingId] = useState<number | null>(null);
    const [internalUploading, setInternalUploading] = useState(false);
    const [portalUploading, setPortalUploading] = useState(false);
    const uploading = internalUploading || portalUploading;
    const count = card.photos.length + card.customerUpdate.photos.length;
    const openIssues = openIssueCount(card);
    const photo =
        [...card.photos, ...card.customerUpdate.photos].find(
            (item) => item.id === annotatingId,
        ) ?? null;
    const photoIsShared =
        photo !== null &&
        card.customerUpdate.photos.some((item) => item.id === photo.id);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (uploading) {
                    return;
                }

                setOpen(next);

                if (!next) {
                    setAnnotatingId(null);
                }
            }}
        >
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    size="sm"
                    aria-label={`Manage photos for ${card.name}`}
                >
                    <Images />
                    Photos{count > 0 ? ` (${count})` : ''}
                    {openIssues > 0 ? ` · ${openIssues} open` : ''}
                </Button>
            </DialogTrigger>
            <DialogContent
                className={
                    photo
                        ? 'flex h-[92dvh] max-h-[92dvh] flex-col overflow-hidden sm:max-w-6xl'
                        : 'max-h-[90dvh] overflow-y-auto sm:max-w-3xl'
                }
                onEscapeKeyDown={(event) => {
                    if (uploading) event.preventDefault();
                }}
                onInteractOutside={(event) => {
                    if (uploading) event.preventDefault();
                }}
            >
                <DialogHeader>
                    <DialogTitle>
                        {photo
                            ? `${card.name} · ${photo.name}`
                            : `${card.name} · Photos`}
                    </DialogTitle>
                    <DialogDescription>
                        {photo
                            ? photoIsShared
                                ? 'Circle, point at, or label an issue. Check it off when the work is done. These marks appear on the customer portal.'
                                : 'Circle, point at, or label an issue. Check it off when the work is done. Customers cannot see marks on internal photos.'
                            : 'Keep reference photos private, or share progress with the customer.'}
                    </DialogDescription>
                </DialogHeader>
                {photo ? (
                    <CardPhotoAnnotator
                        slug={slug}
                        submissionId={submissionId}
                        cardId={card.id}
                        photo={photo}
                        onBack={() => setAnnotatingId(null)}
                    />
                ) : (
                    <WorkspaceTabs
                        label="Photo visibility"
                        value={tab}
                        onValueChange={setTab}
                        tabs={[
                            {
                                value: 'internal',
                                label: `Internal (${card.photos.length})`,
                                content: (
                                    <CardPhotos
                                        slug={slug}
                                        submissionId={submissionId}
                                        card={card}
                                        onUploadingChange={setInternalUploading}
                                        onAnnotate={(item) =>
                                            setAnnotatingId(item.id)
                                        }
                                    />
                                ),
                            },
                            {
                                value: 'portal',
                                label: `Customer portal (${card.customerUpdate.photos.length})`,
                                content: (
                                    <CardCustomerPhotos
                                        slug={slug}
                                        submissionId={submissionId}
                                        card={card}
                                        kinds={kinds}
                                        onUploadingChange={setPortalUploading}
                                        onAnnotate={(item) =>
                                            setAnnotatingId(item.id)
                                        }
                                    />
                                ),
                            },
                        ]}
                    />
                )}
                <Button
                    type="button"
                    variant="outline"
                    className="justify-self-end"
                    disabled={uploading}
                    onClick={() => setOpen(false)}
                >
                    Done
                </Button>
            </DialogContent>
        </Dialog>
    );
}
