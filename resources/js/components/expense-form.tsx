import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { Expense, Option } from '@/types';

type Props = {
    expense?: Expense;
    categories: Option[];
    errors: Record<string, string>;
};

export default function ExpenseFormFields({
    expense,
    categories,
    errors,
}: Props) {
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <FormField
                id="description"
                label="Description"
                error={errors.description}
                className="sm:col-span-2"
            >
                <Input
                    id="description"
                    name="description"
                    required
                    autoFocus
                    defaultValue={expense?.description ?? ''}
                    placeholder="Cleaning solution, bubble mailers…"
                />
            </FormField>
            <FormField id="amount" label="Amount" error={errors.amount}>
                <Input
                    id="amount"
                    name="amount"
                    type="number"
                    min="0.01"
                    step="0.01"
                    inputMode="decimal"
                    required
                    defaultValue={expense?.amount ?? ''}
                />
            </FormField>
            <FormField id="occurred_at" label="Date" error={errors.occurred_at}>
                <Input
                    id="occurred_at"
                    name="occurred_at"
                    type="date"
                    required
                    defaultValue={
                        expense?.occurred_at ??
                        new Date().toISOString().slice(0, 10)
                    }
                />
            </FormField>
            <FormField
                id="category"
                label="Category"
                error={errors.category}
                className="sm:col-span-2"
            >
                <NativeSelect
                    id="category"
                    name="category"
                    required
                    defaultValue={expense?.category ?? categories[0]?.value}
                >
                    {categories.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>
            <FormField
                id="notes"
                label="Notes"
                error={errors.notes}
                className="sm:col-span-2"
            >
                <Textarea
                    id="notes"
                    name="notes"
                    rows={3}
                    defaultValue={expense?.notes ?? ''}
                />
            </FormField>
        </div>
    );
}
