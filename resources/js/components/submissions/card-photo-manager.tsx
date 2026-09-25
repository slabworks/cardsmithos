import { Images } from 'lucide-react';
import { useState } from 'react';
import CardCustomerPhotos from '@/components/submissions/card-customer-photos';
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
    const [internalUploading, setInternalUploading] = useState(false);
    const [portalUploading, setPortalUploading] = useState(false);
    const uploading = internalUploading || portalUploading;
    const count = card.photos.length + card.customerUpdate.photos.length;

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!uploading) setOpen(next);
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
                </Button>
            </DialogTrigger>
            <DialogContent
                className="max-h-[90dvh] overflow-y-auto sm:max-w-3xl"
                onEscapeKeyDown={(event) => {
                    if (uploading) event.preventDefault();
                }}
                onInteractOutside={(event) => {
                    if (uploading) event.preventDefault();
                }}
            >
                <DialogHeader>
                    <DialogTitle>{card.name} · Photos</DialogTitle>
                    <DialogDescription>
                        Keep reference photos private, or share progress with
                        the customer.
                    </DialogDescription>
                </DialogHeader>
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
                                />
                            ),
                        },
                    ]}
                />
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
