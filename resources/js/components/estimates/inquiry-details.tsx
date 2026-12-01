import { usePage } from '@inertiajs/react';
import { InquiryAnnotatedPhoto } from '@/components/inquiry-photo-annotations';
import type { EstimateInquiryDetails } from '@/types/estimate';

export default function InquiryDetails({
    details,
    photosOpen = false,
}: {
    details: EstimateInquiryDetails | null;
    photosOpen?: boolean;
}) {
    const { inquiriesEnabled } = usePage().props;
    if (!inquiriesEnabled || !details) return null;
    return (
        <div className="space-y-3 rounded-lg border p-4">
            <h3 className="text-sm font-semibold">Customer reported damage</h3>
            {details.issueLabels.length ? (
                <ul className="flex flex-wrap gap-2">
                    {details.issueLabels.map((label) => (
                        <li
                            key={label}
                            className="bg-muted rounded-full px-3 py-1 text-xs"
                        >
                            {label}
                        </li>
                    ))}
                </ul>
            ) : null}
            {details.notes ? (
                <p className="text-sm wrap-break-word whitespace-pre-wrap">
                    {details.notes}
                </p>
            ) : null}
            {details.photos.length ? (
                <details open={photosOpen} className="space-y-3">
                    <summary className="cursor-pointer text-sm">
                        View {details.photos.length} customer photo
                        {details.photos.length === 1 ? '' : 's'} and annotations
                    </summary>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        {details.photos.map((photo, index) => (
                            <div key={photo.id} className="space-y-2">
                                <a
                                    href={photo.url}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-label={`Open original customer photo ${index + 1}`}
                                >
                                    <InquiryAnnotatedPhoto
                                        url={photo.url}
                                        name={`Customer damage photo ${index + 1}`}
                                        pins={photo.annotations}
                                    />
                                </a>
                                <ol className="space-y-1 text-xs">
                                    {photo.annotations.map((pin, pinIndex) => (
                                        <li key={pinIndex}>
                                            {pinIndex + 1}. {pin.label}
                                        </li>
                                    ))}
                                </ol>
                            </div>
                        ))}
                    </div>
                </details>
            ) : null}
        </div>
    );
}
