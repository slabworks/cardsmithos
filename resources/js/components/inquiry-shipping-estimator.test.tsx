import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import InquiryShippingEstimator from './inquiry-shipping-estimator';

test.each([
    [18.99, 38],
    [20, 40],
    [20.01, 42],
])('the initial round-trip budget for a $%s box is $%s', (price, budget) => {
    const html = renderToStaticMarkup(
        <InquiryShippingEstimator
            prices={{
                checkedAt: '2026-12-01',
                boxes: [
                    { label: 'Small', price, dimensions: '32 × 24 × 8 cm' },
                ],
            }}
        />,
    );

    expect(html).toContain(`About $${budget} CAD`);
    expect(html).toContain(`$${price.toFixed(2)} each.`);
    expect(html).toContain('Sending + return shipping');
    expect(html).toContain('Prices checked 2026-12-01');
});
