export type Option = {
    value: string;
    label: string;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
};

export type StatusColor =
    | 'amber'
    | 'blue'
    | 'emerald'
    | 'gray'
    | 'red'
    | 'violet'
    | 'sky'
    | 'slate';

export type ShopSettings = {
    company_name: string | null;
    store_slug: string | null;
    bio: string | null;
    hourly_rate: string | null;
    default_fixed_rate: string | null;
    currency: string;
    tax_rate: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    instagram_handle: string | null;
    tiktok_handle: string | null;
    country: string | null;
    location_name: string | null;
    mailing_address: string | null;
    is_listed_in_directory: boolean;
    sends_shipping_instructions_on_sign: boolean;
};

export type Address = {
    address_line: string | null;
    address_city: string | null;
    address_region: string | null;
    address_postal_code: string | null;
    address_country: string | null;
};

export type CustomerListItem = {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    platform: string | null;
    platformLabel: string | null;
    handle: string | null;
    submissionsCount: number;
    createdAt: string | null;
};

export type Customer = Address & {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    platform: string | null;
    platformLabel: string | null;
    handle: string | null;
    referral_source: string | null;
    referralSourceLabel: string | null;
    notes: string | null;
    hasSignedWaiver: boolean;
    createdAt: string | null;
};

export type CustomerSummary = Address & {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    platformLabel: string | null;
    handle: string | null;
};

export type CustomerOption = {
    id: number;
    name: string;
    hasSignedWaiver: boolean;
};

export type SubmissionSummary = {
    id: number;
    status: string;
    statusLabel: string;
    statusColor: StatusColor;
    notes: string | null;
    customer: { id: number; name: string; email: string | null } | null;
    cardsCount: number;
    waiverSigned: boolean;
    portalUrl: string | null;
    createdAt: string | null;
};

export type Waiver = {
    id: number;
    status: string;
    statusLabel: string;
    statusColor: StatusColor;
    isSigned: boolean;
    isExpired: boolean;
    expiresAt: string;
    signedAt: string | null;
    signerName: string | null;
    signerEmail: string | null;
    packageCode: string | null;
    shippingInstructionsSentAt: string | null;
    signingUrl: string | null;
    customer: { id: number; name: string } | null;
    createdAt: string | null;
};

export type CircleGeometry = {
    x: number;
    y: number;
    width: number;
    height: number;
};

export type ArrowGeometry = {
    x1: number;
    y1: number;
    x2: number;
    y2: number;
};

export type TextGeometry = {
    x: number;
    y: number;
};

export type CardPhotoMark =
    | {
          id: number;
          type: 'circle';
          label: string;
          geometry: CircleGeometry;
          completed: boolean;
      }
    | {
          id: number;
          type: 'arrow';
          label: string;
          geometry: ArrowGeometry;
          completed: boolean;
      }
    | {
          id: number;
          type: 'text';
          label: string;
          geometry: TextGeometry;
          completed: boolean;
      };

export type CardPhoto = {
    id: number;
    name: string;
    url: string;
    thumbUrl?: string;
    size: number;
    marks?: CardPhotoMark[];
};

export type CustomerPhoto = CardPhoto & {
    kind: string;
    kindLabel: string;
};

export type CardCustomerUpdate = {
    status: string;
    statusLabel: string;
    statusColor: StatusColor;
    steps_taken: string | null;
    steps: string[];
    discussion: string | null;
    photos: CustomerPhoto[];
};

export type CardTreatment = {
    runId?: string | null;
    id: number;
    stage: string;
    stageLabel: string;
    notes: string | null;
    startedAt: string;
    endedAt: string | null;
    remindAt: string | null;
    reminderSentAt: string | null;
    startedBy: string | null;
};

export type TemperatureUnit = 'C' | 'F';

export type RunReading = {
    tempUnit?: TemperatureUnit;
    phase: string;
    time: string;
    weight: string;
    temp?: string | null;
    rh?: string | null;
};
export type TechniqueStep = {
    tempUnit?: TemperatureUnit;
    id?: string;
    unexpected?: string | null;
    readings?: RunReading[];
    name: string;
    variant?: string | null;
    details?: Record<string, string | null>;
    note?: string | null;
    reminder?: string | null;
};
export type TreatmentWorksheetData = {
    version: number;
    finish: string;
    weight: string | null;
    products: string[];
    steps: TechniqueStep[];
};

export type Card = {
    sharedAttemptId?: number | null;
    treatmentWorksheet?: TreatmentWorksheetData | null;
    quotedFee?: string | null;
    id: number;
    catalog_card_id: number | null;
    name: string;
    tcg: string;
    tcgLabel: string;
    collector_number: string | null;
    work_done: string | null;
    status: string;
    statusLabel: string;
    statusColor: StatusColor;
    condition_before: string | null;
    conditionBeforeLabel: string | null;
    condition_after: string | null;
    conditionAfterLabel: string | null;
    restoration_time: number | null;
    rate_type: string;
    rateTypeLabel: string;
    estimated_fee: string | null;
    declared_value: string | null;
    fee_is_manual: boolean;
    imageUrl: string | null;
    photos: CardPhoto[];
    customerUpdate: CardCustomerUpdate;
    treatments: CardTreatment[];
    repairSteps: {
        id: number;
        description: string;
        completedAt: string | null;
    }[];
};

export type Payment = {
    id: number;
    amount: string;
    paid_at: string;
    method: string;
    methodLabel: string;
    reference: string | null;
};

export type Shipment = Address & {
    id: number;
    direction: string;
    directionLabel: string;
    amount: string;
    shipped_at: string | null;
    hasShipped: boolean;
    carrier: string | null;
    carrierLabel: string | null;
    reference: string | null;
    tracking_number: string | null;
};

export type SubmissionTotals = {
    fees: string;
    shipping: string;
    tax: string;
    taxRate: number;
    paid: string;
    balance: string;
};

export type WorkflowOptions = {
    submissionStatuses: Option[];
    cardStatuses: Option[];
    treatmentStages: Option[];
    customerCardStatuses: Option[];
    customerPhotoKinds: Option[];
    cardConditions: Option[];
    tcgs: Option[];
    catalogGames: string[];
    rateTypes: Option[];
    paymentMethods: Option[];
    shipmentDirections: Option[];
    shipmentCarriers: Option[];
};

export type Todo = {
    id: number;
    body: string;
    completed: boolean;
    dueOn: string | null;
    overdue: boolean;
    dueToday: boolean;
    remindOn: string | null;
    remindDaysBefore: number | null;
    reminderSent: boolean;
};

export type Expense = {
    id: number;
    description: string;
    amount: string;
    category: string;
    categoryLabel: string;
    categoryColor: StatusColor;
    occurred_at: string;
    notes: string | null;
};

export type DirectoryShop = {
    logoUrl: string | null;
    slug: string;
    name: string;
    bio: string | null;
    country: string | null;
    locationName: string | null;
    contactEmail: string | null;
    contactPhone: string | null;
    instagramHandle: string | null;
    tiktokHandle: string | null;
};

export type InvoiceItem = {
    card_id?: number;
    description: string;
    quantity: number;
    unit_price: number;
};

export type DashboardStats = {
    customers: number;
    openSubmissions: number;
    cardsInProgress: number;
    unsignedWaivers: number;
    revenueThisMonth: string;
    expensesThisMonth: string;
};

export type SubmissionWorkspaceProps = WorkflowOptions & {
    sourceEstimateId: number | null;
    submission: SubmissionSummary;
    customer: CustomerSummary;
    waiver: Waiver | null;
    cards: Card[];
    payments: Payment[];
    shipments: Shipment[];
    totals: SubmissionTotals;
    shop: {
        currency: string;
        hourlyRate: string | null;
        defaultFixedRate: string | null;
    };
    customers?: CustomerOption[];
};
