import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';

import type { TemperatureUnit } from '@/types';

export function convertTemperature(
    value: string,
    from: TemperatureUnit,
    to: TemperatureUnit,
): string {
    if (value === '' || from === to) return value;

    const degrees = Number(value);
    const converted =
        to === 'F' ? (degrees * 9) / 5 + 32 : ((degrees - 32) * 5) / 9;
    return String(Number(converted.toFixed(6)));
}

export default function TemperatureInput({
    label,
    storedUnit,
    unit = storedUnit,
    onUnitChange,
    value,
    onChange,
    min,
}: {
    label: string;
    storedUnit: TemperatureUnit;
    unit?: TemperatureUnit;
    onUnitChange: (unit: TemperatureUnit) => void;
    value: string;
    onChange: (value: string) => void;
    min?: string;
}) {
    const [draft, setDraft] = useState<{
        unit: TemperatureUnit;
        entered: string;
        stored: string;
    } | null>(null);
    const displayed =
        draft?.unit === unit && draft.stored === value
            ? draft.entered
            : convertTemperature(value, storedUnit, unit);

    return (
        <div className="grid gap-1 text-sm">
            <label>
                {label} (°{unit})
                <Input
                    type="number"
                    className="w-28"
                    step="any"
                    min={
                        min === undefined
                            ? undefined
                            : convertTemperature(min, storedUnit, unit)
                    }
                    value={displayed}
                    onChange={(event) => {
                        const entered = event.target.value;
                        const stored = convertTemperature(
                            entered,
                            unit,
                            storedUnit,
                        );
                        setDraft({ unit, entered, stored });
                        onChange(stored);
                    }}
                />
            </label>
            <NativeSelect
                aria-label={label + ' unit'}
                value={unit}
                onChange={(event) => {
                    setDraft(null);
                    onUnitChange(event.target.value as TemperatureUnit);
                }}
            >
                <option value="C">°C</option>
                <option value="F">°F</option>
            </NativeSelect>
        </div>
    );
}
