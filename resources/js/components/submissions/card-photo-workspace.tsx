import { useState } from 'react';
import InquiryDetails from '@/components/estimates/inquiry-details';
import CardCustomerPhotos from '@/components/submissions/card-customer-photos';
import CardPhotoAnnotator from '@/components/submissions/card-photo-annotator';
import CardPhotos from '@/components/submissions/card-photos';
import WorkspaceTabs from '@/components/submissions/workspace-tabs';
import type { Card, Option } from '@/types';
import type { EstimateInquiryDetails } from '@/types/estimate';

type Props = {
    slug: string;
    submissionId: number;
    card: Card;
    kinds: Option[];
    inquiryDetails: EstimateInquiryDetails | null;
};

export default function CardPhotoWorkspace({
    slug,
    submissionId,
    card,
    kinds,
    inquiryDetails,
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
            onValueChange={(next) => {
                if (!uploading) setTab(next);
            }}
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
                            onAnnotate={(item) => {
                                if (!uploading) setAnnotatingId(item.id);
                            }}
                        />
                    ),
                },
                {
                    value: 'portal',
                    label: `Customer portal (${card.customerUpdate.photos.length})`,
                    shortLabel: `Portal (${card.customerUpdate.photos.length})`,
                    content: (
                        <CardCustomerPhotos
                            slug={slug}
                            submissionId={submissionId}
                            card={card}
                            kinds={kinds}
                            onUploadingChange={setPortalUploading}
                            onAnnotate={(item) => {
                                if (!uploading) setAnnotatingId(item.id);
                            }}
                        />
                    ),
                },
                ...(inquiryDetails
                    ? [
                          {
                              value: 'inquiry',
                              label: `Original inquiry (${inquiryDetails.photos.length})`,
                              shortLabel: `Inquiry (${inquiryDetails.photos.length})`,
                              content: tab === 'inquiry' && (
                                  <InquiryDetails
                                      details={inquiryDetails}
                                      photosOpen
                                  />
                              ),
                          },
                      ]
                    : []),
            ]}
        />
    );
}
