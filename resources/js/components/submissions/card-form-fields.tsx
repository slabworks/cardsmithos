import { useState } from 'react';
import FormField from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { formatMoney } from '@/lib/format';
import type { Card, Option } from '@/types';

type Props = {
    card?: Card;
    errors: Record<string, string>;
    tcgs: Option[];
    cardStatuses: Option[];
    cardConditions: Option[];
    rateTypes: Option[];
    waiverSigned: boolean;
    shop: {
        currency: string;
        hourlyRate: string | null;
        defaultFixedRate: string | null;
    };
};

function minutesFromSeconds(seconds: number | null | undefined): string {
    return seconds ? String(Math.round(seconds / 60)) : '';
}

export default function CardFormFields({
    card,
    errors,
    tcgs,
    cardStatuses,
    cardConditions,
    rateTypes,
    waiverSigned,
    shop,
}: Props) {
    const [rateType, setRateType] = useState(card?.rate_type ?? 'flat');
    const [minutes, setMinutes] = useState(
        minutesFromSeconds(card?.restoration_time),
    );
    const [manualFee, setManualFee] = useState(
        card?.fee_is_manual ? (card.estimated_fee ?? '') : '',
    );

    const hourly = Number(shop.hourlyRate ?? 0);
    const flat = Number(shop.defaultFixedRate ?? 0);
    const computedFee =
        rateType === 'hourly' ? (Number(minutes || 0) / 60) * hourly : flat;

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <FormField
                id="card-name"
                label="Card"
                error={errors.name}
                className="sm:col-span-2"
            >
                <Input
                    id="card-name"
                    name="name"
                    required
                    autoFocus
                    defaultValue={card?.name ?? ''}
                    placeholder="Charizard 4/102 Base Set"
                />
            </FormField>

            <FormField id="card-tcg" label="Game" error={errors.tcg}>
                <NativeSelect
                    id="card-tcg"
                    name="tcg"
                    required
                    defaultValue={card?.tcg ?? tcgs[0]?.value}
                >
                    {tcgs.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>

            <FormField
                id="card-status"
                label="Status"
                error={errors.status}
                hint={
                    waiverSigned
                        ? undefined
                        : 'Only "Pending" is allowed until the waiver is signed.'
                }
            >
                <NativeSelect
                    id="card-status"
                    name="status"
                    defaultValue={card?.status ?? 'pending'}
                >
                    {cardStatuses.map((option) => (
                        <option
                            key={option.value}
                            value={option.value}
                            disabled={
                                !waiverSigned && option.value !== 'pending'
                            }
                        >
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>

            <FormField
                id="card-condition-before"
                label="Condition before"
                error={errors.condition_before}
            >
                <NativeSelect
                    id="card-condition-before"
                    name="condition_before"
                    defaultValue={card?.condition_before ?? ''}
                >
                    <option value="">—</option>
                    {cardConditions.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>

            <FormField
                id="card-condition-after"
                label="Condition after"
                error={errors.condition_after}
            >
                <NativeSelect
                    id="card-condition-after"
                    name="condition_after"
                    defaultValue={card?.condition_after ?? ''}
                >
                    <option value="">—</option>
                    {cardConditions.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>

            <FormField
                id="card-rate-type"
                label="Billing"
                error={errors.rate_type}
            >
                <NativeSelect
                    id="card-rate-type"
                    name="rate_type"
                    required
                    value={rateType}
                    onChange={(event) => setRateType(event.target.value)}
                >
                    {rateTypes.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            </FormField>

            <FormField
                id="card-minutes"
                label="Time spent (minutes)"
                error={errors.restoration_time}
            >
                <Input
                    id="card-minutes"
                    type="number"
                    min="0"
                    step="1"
                    inputMode="numeric"
                    value={minutes}
                    onChange={(event) => setMinutes(event.target.value)}
                />
                <input
                    type="hidden"
                    name="restoration_time"
                    value={minutes === '' ? '' : Number(minutes) * 60}
                />
            </FormField>

            <FormField
                id="card-fee"
                label="Fee"
                error={errors.estimated_fee}
                hint={
                    manualFee === ''
                        ? `Leave blank to use the shop rate: ${formatMoney(computedFee, shop.currency)}`
                        : 'Manual fee — the shop rate is ignored.'
                }
                className="sm:col-span-2"
            >
                <Input
                    id="card-fee"
                    name="estimated_fee"
                    type="number"
                    min="0"
                    step="0.01"
                    inputMode="decimal"
                    value={manualFee}
                    onChange={(event) => setManualFee(event.target.value)}
                    placeholder={computedFee.toFixed(2)}
                />
            </FormField>

            <FormField
                id="card-work"
                label="Work done"
                error={errors.work_done}
                className="sm:col-span-2"
            >
                <Textarea
                    id="card-work"
                    name="work_done"
                    rows={3}
                    defaultValue={card?.work_done ?? ''}
                    placeholder="Surface clean, corner press, edge whitening touch-up…"
                />
            </FormField>
        </div>
    );
}
