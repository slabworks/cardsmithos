import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import TemperatureInput, { convertTemperature } from './temperature-input';

test('converts between equipment and ambient reading units', () => {
    expect(convertTemperature('37.5', 'C', 'F')).toBe('99.5');
    expect(convertTemperature('23', 'F', 'C')).toBe('-5');
    expect(convertTemperature('0', 'C', 'F')).toBe('32');
});

test('keeps optional temperatures empty and preserves values in their original unit', () => {
    expect(convertTemperature('', 'F', 'C')).toBe('');
    expect(convertTemperature('100.125', 'F', 'F')).toBe('100.125');
});

test('reopens a saved room reading in the selected unit and defaults older readings to Celsius', () => {
    const props = {
        label: 'Room temperature',
        value: '20',
        storedUnit: 'C' as const,
        onChange: () => {},
        onUnitChange: () => {},
    };
    const saved = renderToStaticMarkup(
        createElement(TemperatureInput, { ...props, unit: 'F' }),
    );
    expect(saved).toContain('Room temperature (°F)');
    expect(saved).toContain('value="68"');
    const legacy = renderToStaticMarkup(createElement(TemperatureInput, props));
    expect(legacy).toContain('Room temperature (°C)');
    expect(legacy).toContain('value="20"');
});
