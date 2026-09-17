import FormField from '@/components/form-field';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { Card, Option } from '@/types';

type Props = {
    card: Card;
    errors: Record<string, string>;
    customerCardStatuses: Option[];
};

export default function CardCustomerFacingFields({
    card,
    errors,
    customerCardStatuses,
}: Props) {
    return (
        <div className="grid gap-4 border-t pt-4 sm:grid-cols-2">
            <div className="space-y-1 sm:col-span-2">
                <h3 className="text-sm font-medium">Customer facing</h3>
                <p className="text-muted-foreground text-xs">
                    Shown on the customer portal for this card. Shop notes and
                    fees stay private.
                </p>
            </div>

            <FormField
                id="customer-status"
                label="Portal status"
                error={errors.customer_status}
            >
                <NativeSelect
                    id="customer-status"
                    name="customer_status"
                    defaultValue={card.customerUpdate.status}
                >
                    {customerCardStatuses.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>

            <FormField
                id="customer-steps"
                label="Steps taken"
                error={errors.customer_steps_taken}
                hint="One step per line."
                className="sm:col-span-2"
            >
                <Textarea
                    id="customer-steps"
                    name="customer_steps_taken"
                    rows={4}
                    defaultValue={card.customerUpdate.steps_taken ?? ''}
                    placeholder={
                        'Received and photographed.\nSurface clean started.\nPressing the crease.'
                    }
                />
            </FormField>

            <FormField
                id="customer-discussion"
                label="Things to discuss"
                error={errors.customer_discussion}
                hint="Questions or issues the customer should see."
                className="sm:col-span-2"
            >
                <Textarea
                    id="customer-discussion"
                    name="customer_discussion"
                    rows={3}
                    defaultValue={card.customerUpdate.discussion ?? ''}
                    placeholder="The back has a small split. Want us to stop or continue?"
                />
            </FormField>
        </div>
    );
}
