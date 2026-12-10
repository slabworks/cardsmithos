import TemperatureInput from './temperature-input';
import RunMeasurements from './run-measurements';
import { guide } from '@/routes/repair-bible';
import { useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowDown, ArrowUp, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { treatmentWorksheet } from '@/routes/submissions/cards';
import type {
    Card,
    SubmissionSummary,
    TechniqueStep,
    TreatmentWorksheetData,
} from '@/types';
import {
    fields,
    finishes,
    moveTechnique,
    polishingCautions,
    products,
    surfaceProducts,
    techniques,
} from './treatment-techniques';

const panel = 'space-y-3 rounded-xl border p-4';
const label = 'grid gap-1 text-sm';
const categories = [...new Set(techniques.map((t) => t.category))];

export default function TreatmentWorksheet({
    card,
    submission,
    editable,
    now,
}: {
    card: Card;
    submission: SubmissionSummary;
    editable: boolean;
    now: number | null;
}) {
    const slug = useCurrentTeamSlug();
    const form = useForm<TreatmentWorksheetData>(
        card.treatmentWorksheet ?? {
            version: 0,
            finish: 'unsure',
            weight: '',
            steps: [],
            products: [],
        },
    );
    const [custom, setCustom] = useState('');
    const [customError, setCustomError] = useState('');
    const { steps, finish } = form.data;
    const caution = polishingCautions.includes(finish);
    function add(name: string) {
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, (byte) =>
            byte.toString(16).padStart(2, '0'),
        ).join('');
        const id = [
            hex.slice(0, 8),
            hex.slice(8, 12),
            hex.slice(12, 16),
            hex.slice(16, 20),
            hex.slice(20),
        ].join('-');
        const technique = techniques.find((t) => t.name === name);
        form.setData('steps', [
            ...steps,
            {
                id,
                name,
                variant: technique?.variants?.[0] ?? '',
                details:
                    technique?.fields === 'surface'
                        ? { product: surfaceProducts[0] }
                        : {},
                note: '',
            },
        ]);
    }
    function change(index: number, patch: Partial<TechniqueStep>) {
        form.setData(
            'steps',
            steps.map((step, i) =>
                i === index ? { ...step, ...patch } : step,
            ),
        );
    }
    function addCustom() {
        const name = custom.trim();
        if (
            !name ||
            techniques.some((t) => t.name.toLowerCase() === name.toLowerCase())
        ) {
            setCustomError(
                name
                    ? 'That technique is already listed.'
                    : 'Enter a technique name.',
            );
            return;
        }
        add(name);
        setCustom('');
        setCustomError('');
    }
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put(
                    treatmentWorksheet.url([slug, submission.id, card.id]),
                    { preserveScroll: true },
                );
            }}
        >
            <fieldset
                className="min-w-0 space-y-4"
                disabled={!editable || form.processing}
            >
                <div className={panel}>
                    <div className="flex flex-wrap items-end gap-4">
                        <label className={label}>
                            Card finish
                            <NativeSelect
                                value={finish}
                                onChange={(e) =>
                                    form.setData('finish', e.target.value)
                                }
                            >
                                {finishes.map(([value, name]) => (
                                    <option key={value} value={value}>
                                        {name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </label>
                        <label className={label}>
                            Starting weight (g), optional
                            <Input
                                className="max-w-40"
                                type="number"
                                step="0.01"
                                min="0"
                                value={form.data.weight ?? ''}
                                onChange={(e) =>
                                    form.setData('weight', e.target.value)
                                }
                            />
                        </label>
                    </div>
                </div>
                <section className={panel}>
                    <h3 className="font-semibold">Available techniques</h3>
                    {categories.map((category) => {
                        const available = techniques.filter(
                            (t) => t.category === category,
                        );
                        return (
                            available.length > 0 && (
                                <div key={category}>
                                    <p className="text-muted-foreground mb-1 text-xs font-medium">
                                        {category}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {available.map((t) => (
                                            <Button
                                                key={t.name}
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                className="rounded-full"
                                                title={t.description}
                                                onClick={() => add(t.name)}
                                            >
                                                {t.name}
                                                {t.polishing && caution && (
                                                    <AlertTriangle aria-label="Caution for this finish" />
                                                )}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                            )
                        );
                    })}
                    <div className="flex flex-wrap gap-2">
                        <Input
                            aria-label="Custom technique name"
                            placeholder="Custom technique name"
                            maxLength={150}
                            className="min-w-40 flex-1"
                            value={custom}
                            onChange={(e) => {
                                setCustom(e.target.value);
                                setCustomError('');
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    addCustom();
                                }
                            }}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={addCustom}
                        >
                            Add to list
                        </Button>
                    </div>
                    {customError && <p role="alert">{customError}</p>}
                </section>
                <section className={panel}>
                    <h3 className="font-semibold">Techniques used</h3>
                    {steps.length === 0 && (
                        <p className="text-muted-foreground text-sm">
                            Select a technique above to start the list.
                        </p>
                    )}
                    <ol className="divide-y">
                        {steps.map((step, index) => {
                            const technique = techniques.find(
                                (t) => t.name === step.name,
                            );
                            const timer = card.treatments.find(
                                (t) =>
                                    t.stage === 'technique' &&
                                    (t.runId
                                        ? t.runId === step.id
                                        : !step.id &&
                                          t.stageLabel === step.name) &&
                                    !t.endedAt,
                            );
                            return (
                                <li
                                    key={step.id ?? step.name}
                                    className="space-y-3 py-3"
                                >
                                    <div className="flex items-center gap-2">
                                        <span className="bg-muted rounded-full px-2 text-sm">
                                            {index + 1}
                                        </span>
                                        <strong className="text-sm">
                                            {step.name}
                                        </strong>
                                        <div className="ml-auto flex items-center">
                                            {editable &&
                                                steps.length > 1 &&
                                                ([-1, 1] as const).map(
                                                    (offset) => {
                                                        const direction =
                                                            offset === -1
                                                                ? 'up'
                                                                : 'down';
                                                        return (
                                                            <Button
                                                                key={direction}
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                title={
                                                                    'Move ' +
                                                                    direction
                                                                }
                                                                aria-label={`Move technique ${index + 1}, ${step.name}, ${direction}`}
                                                                disabled={
                                                                    offset ===
                                                                    -1
                                                                        ? index ===
                                                                          0
                                                                        : index ===
                                                                          steps.length -
                                                                              1
                                                                }
                                                                onClick={(
                                                                    event,
                                                                ) => {
                                                                    form.setData(
                                                                        'steps',
                                                                        moveTechnique(
                                                                            steps,
                                                                            index,
                                                                            offset,
                                                                        ),
                                                                    );
                                                                    event.currentTarget.form?.requestSubmit();
                                                                }}
                                                            >
                                                                {offset ===
                                                                -1 ? (
                                                                    <ArrowUp />
                                                                ) : (
                                                                    <ArrowDown />
                                                                )}
                                                            </Button>
                                                        );
                                                    },
                                                )}
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                aria-label={
                                                    'Remove ' + step.name
                                                }
                                                onClick={() =>
                                                    form.setData(
                                                        'steps',
                                                        steps.filter(
                                                            (_, i) =>
                                                                i !== index,
                                                        ),
                                                    )
                                                }
                                            >
                                                <X />
                                            </Button>
                                        </div>
                                    </div>
                                    <p className="text-muted-foreground text-sm">
                                        {technique?.description}{' '}
                                        {technique?.guide && (
                                            <a
                                                className="underline"
                                                target="_blank"
                                                rel="noreferrer"
                                                href={guide.url(
                                                    technique.guide,
                                                )}
                                            >
                                                Read technique guide
                                            </a>
                                        )}
                                    </p>
                                    {technique?.polishing && caution && (
                                        <p className="rounded-md bg-amber-100 p-2 text-sm text-amber-950">
                                            Avoid polishing{' '}
                                            {finish === 'unsure'
                                                ? 'until the finish is identified'
                                                : 'this finish'}{' '}
                                            to protect the surface.
                                        </p>
                                    )}
                                    <div className="flex flex-wrap items-end gap-3">
                                        {technique?.variants && (
                                            <label className={label}>
                                                Version
                                                <NativeSelect
                                                    value={step.variant ?? ''}
                                                    onChange={(e) =>
                                                        change(index, {
                                                            variant:
                                                                e.target.value,
                                                        })
                                                    }
                                                >
                                                    {technique.variants.map(
                                                        (v) => (
                                                            <option key={v}>
                                                                {v}
                                                            </option>
                                                        ),
                                                    )}
                                                </NativeSelect>
                                            </label>
                                        )}
                                        {fields[
                                            technique?.fields ?? 'none'
                                        ].map(([key, title, type]) => {
                                            const value =
                                                step.details?.[key] ?? '';
                                            const update = (v: string) =>
                                                change(index, {
                                                    details: {
                                                        ...step.details,
                                                        [key]: v,
                                                    },
                                                });
                                            if (type === 'temperature') {
                                                return (
                                                    <TemperatureInput
                                                        key={key}
                                                        label={title}
                                                        storedUnit="F"
                                                        unit={step.tempUnit}
                                                        onUnitChange={(
                                                            tempUnit,
                                                        ) =>
                                                            change(index, {
                                                                tempUnit,
                                                            })
                                                        }
                                                        value={value}
                                                        onChange={update}
                                                        min="0"
                                                    />
                                                );
                                            }
                                            if (type === 'check')
                                                return (
                                                    <label
                                                        key={key}
                                                        className="flex items-center gap-2 text-sm"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            checked={
                                                                value === 'yes'
                                                            }
                                                            onChange={(e) =>
                                                                update(
                                                                    e.target
                                                                        .checked
                                                                        ? 'yes'
                                                                        : '',
                                                                )
                                                            }
                                                        />
                                                        {title}
                                                    </label>
                                                );
                                            return (
                                                <label
                                                    key={key}
                                                    className={label}
                                                >
                                                    {title}
                                                    {type === 'select' ? (
                                                        <NativeSelect
                                                            value={value}
                                                            onChange={(e) =>
                                                                update(
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        >
                                                            {surfaceProducts.map(
                                                                (p) => (
                                                                    <option
                                                                        key={p}
                                                                    >
                                                                        {p}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </NativeSelect>
                                                    ) : (
                                                        <Input
                                                            type="number"
                                                            className="w-24"
                                                            min="0"
                                                            step="any"
                                                            value={value}
                                                            onChange={(e) =>
                                                                update(
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    )}
                                                </label>
                                            );
                                        })}
                                    </div>
                                    <RunMeasurements
                                        step={step}
                                        onChange={(patch) =>
                                            change(index, patch)
                                        }
                                    />
                                    <Input
                                        aria-label={'Note for ' + step.name}
                                        placeholder="Add a note"
                                        maxLength={10000}
                                        value={step.note ?? ''}
                                        onChange={(e) =>
                                            change(index, {
                                                note: e.target.value,
                                            })
                                        }
                                    />
                                    <label className={label}>
                                        Email reminder in minutes (optional)
                                        <Input
                                            className="w-40"
                                            type="number"
                                            min="0"
                                            max="43200"
                                            placeholder={
                                                timer
                                                    ? 'Keep reminder'
                                                    : 'No reminder'
                                            }
                                            value={step.reminder ?? ''}
                                            onChange={(e) =>
                                                change(index, {
                                                    reminder: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    {timer?.remindAt && (
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            {timer.reminderSentAt
                                                ? 'Reminder emailed'
                                                : now !== null &&
                                                    Date.parse(
                                                        timer.remindAt,
                                                    ) <= now
                                                  ? 'Reminder due'
                                                  : 'Reminder scheduled'}{' '}
                                            ·{' '}
                                            {new Date(
                                                timer.remindAt,
                                            ).toLocaleString()}{' '}
                                            · {timer.startedBy}
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                type="button"
                                                onClick={() =>
                                                    change(index, {
                                                        reminder: '0',
                                                    })
                                                }
                                            >
                                                {step.reminder === '0'
                                                    ? 'Cancels on save'
                                                    : 'Cancel reminder'}
                                            </Button>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                </section>
                <section className={panel}>
                    <h3 className="font-semibold">Products used</h3>
                    <div className="flex flex-wrap gap-2">
                        {products.map((p) => {
                            const selected = form.data.products.includes(p);
                            return (
                                <Button
                                    key={p}
                                    type="button"
                                    size="sm"
                                    className="rounded-full"
                                    variant={selected ? 'default' : 'outline'}
                                    aria-pressed={selected}
                                    onClick={() =>
                                        form.setData(
                                            'products',
                                            selected
                                                ? form.data.products.filter(
                                                      (v) => v !== p,
                                                  )
                                                : [...form.data.products, p],
                                        )
                                    }
                                >
                                    {p}
                                </Button>
                            );
                        })}
                    </div>
                </section>
                <section className="bg-muted space-y-2 rounded-xl p-4">
                    <h3 className="font-semibold">
                        Customer preview · Steps taken
                    </h3>
                    {steps.length ? (
                        <ol className="list-decimal space-y-1 pl-5 text-sm">
                            {steps.map((step) => (
                                <li key={step.id ?? step.name}>
                                    {step.name}
                                    {step.variant &&
                                        ' (' + step.variant + ')'}{' '}
                                    ·{' '}
                                    {techniques.find(
                                        (t) => t.name === step.name,
                                    )?.description ?? 'Custom technique'}
                                </li>
                            ))}
                        </ol>
                    ) : (
                        <p className="text-muted-foreground text-sm">
                            Steps appear here as you add techniques.
                        </p>
                    )}
                </section>
                {Object.entries(form.errors).map(([key, message]) => (
                    <p
                        key={key}
                        role="alert"
                        className="text-destructive text-sm"
                    >
                        {message}
                    </p>
                ))}
                {editable ? (
                    <Button disabled={!form.isDirty || form.processing}>
                        Save treatments
                    </Button>
                ) : (
                    <p className="text-muted-foreground text-sm">
                        A signed waiver and an open card and submission are
                        required to edit treatments.
                    </p>
                )}
            </fieldset>
        </form>
    );
}
