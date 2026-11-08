import { useState } from 'react';
import FormField from '@/components/form-field';
import { NativeSelect } from '@/components/ui/native-select';

export type ShippingPrices = {
    checkedAt: string;
    boxes: { label: string; price: number; dimensions: string }[];
};

export default function InquiryShippingEstimator({
    prices,
}: {
    prices: ShippingPrices;
}) {
    const { boxes } = prices;
    const [boxIndex, setBoxIndex] = useState(0);
    const [journey, setJourney] = useState('round-trip');
    const [destination, setDestination] = useState('canada');
    const box = boxes[boxIndex];
    const budget = Math.ceil(box.price) * (journey === 'round-trip' ? 2 : 1);

    return (
        <div className="space-y-4 rounded-xl border p-5">
            <h3 className="font-semibold">Plan your shipping budget</h3>
            <p className="text-muted-foreground text-sm">
                A general estimate based on Canada Post’s published prepaid flat
                rate box prices. This is a planning guide, not a live quote.
            </p>
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField
                    id="shipping-destination"
                    label="Where are the cards travelling?"
                >
                    <NativeSelect
                        id="shipping-destination"
                        value={destination}
                        onChange={(event) => setDestination(event.target.value)}
                    >
                        <option value="canada">Within Canada</option>
                        <option value="international">
                            Across an international border
                        </option>
                    </NativeSelect>
                </FormField>
                {destination === 'canada' ? (
                    <>
                        <FormField
                            id="shipping-box"
                            label="Canada Post flat rate box"
                        >
                            <NativeSelect
                                id="shipping-box"
                                value={boxIndex}
                                onChange={(event) =>
                                    setBoxIndex(Number(event.target.value))
                                }
                            >
                                {boxes.map((item, index) => (
                                    <option key={item.label} value={index}>
                                        {item.label} · {item.dimensions}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField id="shipping-journey" label="Budget for">
                            <NativeSelect
                                id="shipping-journey"
                                value={journey}
                                onChange={(event) =>
                                    setJourney(event.target.value)
                                }
                            >
                                <option value="round-trip">
                                    Sending + return shipping
                                </option>
                                <option value="one-way">
                                    One-way shipping
                                </option>
                            </NativeSelect>
                        </FormField>
                    </>
                ) : null}
            </div>
            <div
                aria-live="polite"
                className="bg-muted space-y-2 rounded-lg p-4"
            >
                {destination === 'canada' ? (
                    <>
                        <p className="text-2xl font-semibold">
                            About ${budget} CAD{' '}
                            <span className="text-muted-foreground text-sm font-normal">
                                before applicable taxes
                            </span>
                        </p>
                        <p className="text-sm">
                            {journey === 'round-trip'
                                ? 'Two separate prepaid boxes, one in each direction.'
                                : 'One prepaid box in one direction.'}{' '}
                            Published {box.label.toLowerCase()} box price: $
                            {box.price.toFixed(2)} each.
                        </p>
                    </>
                ) : (
                    <p className="text-sm">
                        International shipping varies too widely for this
                        domestic estimate. Ask the shop for guidance on
                        shipping, customs, and return costs before mailing your
                        cards.
                    </p>
                )}
            </div>
            <p className="text-muted-foreground text-xs">
                Prices checked {prices.checkedAt}; confirm current pricing
                before mailing.{' '}
                <a
                    className="underline underline-offset-2"
                    href="https://www.canadapost-postescanada.ca/cpc/en/personal/stamps-and-packaging/flat-rate-box.page"
                    target="_blank"
                    rel="noreferrer"
                >
                    Canada Post box sizes and prices
                </a>
            </p>
        </div>
    );
}
