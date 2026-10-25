export type EstimateItem = {
    id: number;
    catalogCardId: number | null;
    imageUrl: string | null;
    name: string;
    tcg: string;
    tcgLabel: string;
    collectorNumber: string | null;
    setName: string | null;
    feeCents: number;
    decision: 'approved' | 'declined' | null;
};

export type Estimate = {
    id: number;
    status: 'draft' | 'sent' | 'responded';
    statusLabel: string;
    currency: string;
    taxBasisPoints: number;
    customerName: string;
    customerEmail: string;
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
    id: number;
    signerName: string | null;
    signerEmail: string | null;
    cardCount: number;
};

export type EstimateSummary = {
    id: number;
    status: string;
    statusLabel: string;
    customerName: string;
    customerEmail: string;
    waiverId: number;
    cardsCount: number;
    totalCents: number | null;
    currency: string;
    updatedAt: string | null;
};
