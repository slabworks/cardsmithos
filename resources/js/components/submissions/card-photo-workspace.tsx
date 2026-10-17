import { useState } from 'react';
import CardCustomerPhotos from '@/components/submissions/card-customer-photos';
import CardPhotoAnnotator from '@/components/submissions/card-photo-annotator';
import CardPhotos from '@/components/submissions/card-photos';
import WorkspaceTabs from '@/components/submissions/workspace-tabs';
import type { Card, Option } from '@/types';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    kinds: Option[];
};

export default function CardPhotoWorkspace({
    slug,
    submissionId,
    card,
    kinds,
}: Props) {
    const [tab, setTab] = useState('internal');
    const [annotatingId, setAnnotatingId] = useState<number | null>(null);
    const [internalUploading, setInternalUploading] = useState(false);
    const [portalUploading, setPortalUploading] = useState(false);
    const uploading = internalUploading || portalUploading;
    const photo =
        [...card.photos, ...card.customerUpdate.photos].find(
            (item) => item.id === annotatingId,
        ) ?? null;

    if (photo) {
        return (
            <CardPhotoAnnotator
                slug={slug}
                submissionId={submissionId}
                cardId={card.id}
                photo={photo}
                onBack={() => {
                    if (!uploading) {
                        setAnnotatingId(null);
                    }
                }}
            />
        );
    }

    return (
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
                            onAnnotate={(item) => setAnnotatingId(item.id)}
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
                            onAnnotate={(item) => setAnnotatingId(item.id)}
                        />
                    ),
                },
            ]}
        />
    );
}
