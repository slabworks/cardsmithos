export type EstimateInquiryDetails = {
    issueLabels: string[];
    notes: string | null;
    photos: {
        id: number;
        url: string;
        annotations: { x: number; y: number; label: string }[];
    }[];
};

export type EstimateItem = {
    id: number;
    catalogCardId: number | null;
    imageUrl: string | null;
    name: string;
    tcg: string;
    tcgLabel: string;
    collectorNumber: string | null;
    setName: string | null;
    repairNotes: string | null;
    feeCents: number;
    decision: 'approved' | 'declined' | null;
    inquiryDetails: EstimateInquiryDetails | null;
};

export type Estimate = {
    id: number;
    inquiryId: number | null;
    status: 'draft' | 'sent' | 'responded';
    statusLabel: string;
    currency: string;
    taxBasisPoints: number;
    customerName: string;
    customerEmail: string | null;
    terms: string;
    publishedAt: string | null;
    expiresAt: string | null;
    expired: boolean;
    respondedAt: string | null;
    signerName: string | null;
    customerNote: string | null;
    customerUrl: string | null;
    totals: { subtotal: number; tax: number; total: number };
    approvedTotals: {
        subtotal: number | null;
        tax: number | null;
        total: number | null;
    };
    items: EstimateItem[];
};

export type EstimateWaiver = {
    customerId: number | null;
    id: number;
    isSigned: boolean;
    isExpired: boolean;
    shippingInstructionsSentAt: string | null;
    signingUrl: string | null;
    signerName: string | null;
    signerEmail: string | null;
    cardCount: number;
};

export type EstimateSummary = {
    id: number;
    status: string;
    statusLabel: string;
    customerName: string;
    customerEmail: string | null;
    waiverId: number | null;
    inquiryId: number | null;
    cardsCount: number;
    totalCents: number | null;
    currency: string;
    updatedAt: string | null;
};
