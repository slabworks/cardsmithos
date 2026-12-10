import TemperatureInput from './temperature-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { TechniqueStep, RunReading } from '@/types';

export default function RunMeasurements({
    step,
    onChange,
}: {
    step: TechniqueStep;
    onChange: (patch: Partial<TechniqueStep>) => void;
}) {
    const readings = step.readings ?? [];
    function update(index: number, patch: Partial<RunReading>) {
        onChange({
            readings: readings.map((r, i) =>
                i === index ? { ...r, ...patch } : r,
            ),
        });
    }
    return (
        <details className="rounded-md border p-3">
            <summary className="cursor-pointer text-sm font-medium">
                Measurements (optional)
                {readings.length ? ' (' + readings.length + ')' : ''}
            </summary>
            <div className="mt-3 space-y-3">
                {readings.map((reading, index) => (
                    <fieldset
                        key={index}
                        className="flex flex-wrap items-end gap-2 border-b pb-3"
                    >
                        <legend className="text-sm font-medium">
                            Reading {index + 1}
                        </legend>
                        <label>
                            Phase
                            <NativeSelect
                                value={reading.phase}
                                onChange={(e) =>
                                    update(index, { phase: e.target.value })
                                }
                            >
                                {['start', 'intermediate', 'finish'].map(
                                    (v) => (
                                        <option key={v} value={v}>
                                            {v}
                                        </option>
                                    ),
                                )}
                            </NativeSelect>
                        </label>
                        <label>
                            Time (UTC)
                            <Input
                                type="datetime-local"
                                required
                                value={reading.time}
                                onChange={(e) =>
                                    update(index, { time: e.target.value })
                                }
                            />
                        </label>
                        {(
                            [
                                ['weight', 'Weight (g)'],
                                ['temp', 'Room temperature'],
                                ['rh', 'Room humidity (% RH)'],
                            ] as const
                        ).map(([key, title]) =>
                            key === 'temp' ? (
                                <TemperatureInput
                                    key={key}
                                    label={title}
                                    storedUnit="C"
                                    unit={reading.tempUnit}
                                    onUnitChange={(tempUnit) =>
                                        update(index, { tempUnit })
                                    }
                                    value={reading.temp ?? ''}
                                    onChange={(temp) => update(index, { temp })}
                                />
                            ) : (
                                <label key={key}>
                                    {title}
                                    <Input
                                        className="w-28"
                                        type="number"
                                        step="any"
                                        required={key === 'weight'}
                                        min={0}
                                        max={key === 'rh' ? 100 : undefined}
                                        value={reading[key] ?? ''}
                                        onChange={(e) =>
                                            update(index, {
                                                [key]: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                            ),
                        )}
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() =>
                                onChange({
                                    readings: readings.filter(
                                        (_, i) => i !== index,
                                    ),
                                })
                            }
                        >
                            Remove reading
                        </Button>
                    </fieldset>
                ))}
                <div className="flex flex-wrap gap-2">
                    {(['start', 'intermediate', 'finish'] as const).map(
                        (phase) => (
                            <Button
                                key={phase}
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    onChange({
                                        readings: [
                                            ...readings,
                                            {
                                                time: new Date()
                                                    .toISOString()
                                                    .slice(0, 16),
                                                phase,
                                                weight: '',
                                            },
                                        ],
                                    })
                                }
                            >
                                {phase === 'start'
                                    ? 'Add before weight'
                                    : phase === 'finish'
                                      ? 'Add after weight'
                                      : 'Add intermediate reading'}
                            </Button>
                        ),
                    )}
                </div>
                <label className="grid gap-1 text-sm">
                    Unexpected result (optional)
                    <Textarea
                        maxLength={2000}
                        value={step.unexpected ?? ''}
                        onChange={(e) =>
                            onChange({ unexpected: e.target.value })
                        }
                    />
                </label>
            </div>
        </details>
    );
}
