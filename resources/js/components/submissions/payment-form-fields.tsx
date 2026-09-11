import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import type { Option, Payment } from '@/types';

type Props = {
    payment?: Payment;
    errors: Record<string, string>;
    paymentMethods: Option[];
    suggestedAmount?: string;
};

export default function PaymentFormFields({
    payment,
    errors,
    paymentMethods,
    suggestedAmount,
}: Props) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <FormField id="payment-amount" label="Amount" error={errors.amount}>
                <Input
                    id="payment-amount"
                    name="amount"
                    type="number"
                    min="0.01"
                    step="0.01"
                    inputMode="decimal"
                    required
                    autoFocus
                    defaultValue={payment?.amount ?? suggestedAmount ?? ''}
                />
            </FormField>
            <FormField
                id="payment-paid-at"
                label="Paid on"
                error={errors.paid_at}
            >
                <Input
                    id="payment-paid-at"
                    name="paid_at"
                    type="date"
                    required
                    defaultValue={
                        payment?.paid_at ??
                        new Date().toISOString().slice(0, 10)
                    }
                />
            </FormField>
            <FormField id="payment-method" label="Method" error={errors.method}>
                <NativeSelect
                    id="payment-method"
                    name="method"
                    required
                    defaultValue={payment?.method ?? paymentMethods[0]?.value}
                >
                    {paymentMethods.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            <FormField
                id="payment-reference"
                label="Reference"
                error={errors.reference}
            >
                <Input
                    id="payment-reference"
                    name="reference"
                    defaultValue={payment?.reference ?? ''}
                    placeholder="Transaction ID, memo…"
                />
            </FormField>
        </div>
    );
}
