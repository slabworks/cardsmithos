import { expect, test } from 'vite-plus/test';
import { moveTechnique } from './treatment-techniques';

test('moves complete runs independently when the same technique is repeated', () => {
    const first = { id: 'first', name: 'Humidor', reminder: '10' };
    const second = {
        id: 'second',
        name: 'Humidor',
        readings: [{ phase: 'start', weight: '2', time: '2026-12-09T12:00' }],
    };
    const steps = [first, second];
    const reordered = moveTechnique(steps, 1, -1);
    expect(reordered).toEqual([second, first]);
    expect(steps).toEqual([first, second]);
    expect(moveTechnique(reordered, 0, 1)).toEqual(steps);
    expect(moveTechnique(steps, 0, -1)).toEqual(steps);
    expect(moveTechnique(steps, 1, 1)).toEqual(steps);
});
