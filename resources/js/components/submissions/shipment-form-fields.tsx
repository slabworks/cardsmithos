import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import type { Option, Shipment } from '@/types';

type Props = {
    shipment?: Shipment;
    errors: Record<string, string>;
    shipmentDirections: Option[];
    shipmentCarriers: Option[];
};

export default function ShipmentFormFields({
    shipment,
    errors,
    shipmentDirections,
    shipmentCarriers,
}: Props) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <FormField
                id="shipment-direction"
                label="Direction"
                error={errors.direction}
            >
                <NativeSelect
                    id="shipment-direction"
                    name="direction"
                    required
                    defaultValue={shipment?.direction ?? 'outbound'}
                >
                    {shipmentDirections.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            <FormField
                id="shipment-amount"
                label="Shipping cost"
                error={errors.amount}
            >
                <Input
                    id="shipment-amount"
                    name="amount"
                    type="number"
                    min="0"
                    step="0.01"
                    inputMode="decimal"
                    defaultValue={shipment?.amount ?? ''}
                />
            </FormField>
            <FormField
                id="shipment-shipped-at"
                label="Shipped on"
                error={errors.shipped_at}
            >
                <Input
                    id="shipment-shipped-at"
                    name="shipped_at"
                    type="date"
                    defaultValue={shipment?.shipped_at ?? ''}
                />
            </FormField>
            <FormField
                id="shipment-carrier"
                label="Carrier"
                error={errors.carrier}
            >
                <NativeSelect
                    id="shipment-carrier"
                    name="carrier"
                    defaultValue={shipment?.carrier ?? ''}
                >
                    <option value="">—</option>
                    {shipmentCarriers.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            <FormField
                id="shipment-tracking"
                label="Tracking number"
                error={errors.tracking_number}
            >
                <Input
                    id="shipment-tracking"
                    name="tracking_number"
                    defaultValue={shipment?.tracking_number ?? ''}
                />
            </FormField>
            <FormField
                id="shipment-reference"
                label="Reference"
                error={errors.reference}
            >
                <Input
                    id="shipment-reference"
                    name="reference"
                    defaultValue={shipment?.reference ?? ''}
                />
            </FormField>

            <div className="sm:col-span-2">
                <p className="text-muted-foreground text-xs">
                    Leave the address blank to use the customer's address.
                </p>
            </div>
            <FormField
                id="shipment-address-line"
                label="Street"
                error={errors.address_line}
                className="sm:col-span-2"
            >
                <Input
                    id="shipment-address-line"
                    name="address_line"
                    defaultValue={shipment?.address_line ?? ''}
                />
            </FormField>
            <FormField
                id="shipment-address-city"
                label="City"
                error={errors.address_city}
            >
                <Input
                    id="shipment-address-city"
                    name="address_city"
                    defaultValue={shipment?.address_city ?? ''}
                />
            </FormField>
            <FormField
                id="shipment-address-region"
                label="Province / state"
                error={errors.address_region}
            >
                <Input
                    id="shipment-address-region"
                    name="address_region"
                    defaultValue={shipment?.address_region ?? ''}
                />
            </FormField>
            <FormField
                id="shipment-address-postal"
                label="Postal code"
                error={errors.address_postal_code}
            >
                <Input
                    id="shipment-address-postal"
                    name="address_postal_code"
                    defaultValue={shipment?.address_postal_code ?? ''}
                />
            </FormField>
            <FormField
                id="shipment-address-country"
                label="Country code"
                error={errors.address_country}
            >
                <Input
                    id="shipment-address-country"
                    name="address_country"
                    maxLength={2}
                    className="uppercase"
                    defaultValue={shipment?.address_country ?? ''}
                />
            </FormField>
        </div>
    );
}
