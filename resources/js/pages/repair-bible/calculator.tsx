import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import * as bible from '@/routes/repair-bible';
type Props = {
    methods: string[];
    eras: string[];
    input: { method?: string; era?: string; hours?: number; weight?: number };
    result: {
        runs: number;
        repairs: number;
        weight: number | null;
        reports: { id: number; title: string; result: string }[];
    } | null;
};
export default function Calculator({ methods, eras, input, result }: Props) {
    return (
        <main className="mx-auto max-w-2xl space-y-6 p-4">
            <Head title="Hydration and drying calculator" />
            <Link href={bible.index()} className="text-sm underline">
                Repair database
            </Link>
            <h1 className="text-2xl font-semibold">
                Hydration and drying calculator
            </h1>
            {methods.length === 0 ? (
                <p>
                    Estimates become available as restorers share timed weight
                    readings from completed repairs.
                </p>
            ) : (
                <form
                    method="get"
                    action={bible.calculator.url()}
                    className="grid gap-4 rounded-xl border p-4 sm:grid-cols-2"
                >
                    <label>
                        Method
                        <NativeSelect
                            name="method"
                            required
                            defaultValue={input.method ?? ''}
                        >
                            <option value="" disabled>
                                Select method
                            </option>
                            {methods.map((m) => (
                                <option key={m}>{m}</option>
                            ))}
                        </NativeSelect>
                    </label>
                    <label>
                        Card era or series
                        <NativeSelect name="era" defaultValue={input.era ?? ''}>
                            <option value="">All eras</option>
                            {eras.map((e) => (
                                <option key={e}>{e}</option>
                            ))}
                        </NativeSelect>
                    </label>
                    <label>
                        Starting weight (g)
                        <Input
                            name="weight"
                            type="number"
                            step="any"
                            min="0.0001"
                            max="1000"
                            required
                            defaultValue={input.weight}
                        />
                    </label>
                    <label>
                        Elapsed hours
                        <Input
                            name="hours"
                            type="number"
                            step="any"
                            min="0.0001"
                            max="87600"
                            required
                            defaultValue={input.hours}
                        />
                    </label>
                    <Button>Estimate weight</Button>
                </form>
            )}
            {result && (
                <section className="space-y-2 rounded-xl border p-4">
                    <h2 className="font-semibold">
                        {result.weight === null
                            ? 'More measurements needed'
                            : 'Estimated weight at ' + input.hours + ' hours'}
                    </h2>
                    {result.weight !== null && (
                        <p className="text-3xl font-semibold">
                            {result.weight} g
                        </p>
                    )}
                    <p>
                        {result.runs} matching runs across {result.repairs}{' '}
                        repairs cover this time.
                    </p>
                    <p className="text-muted-foreground text-sm">
                        Estimates require three separate repairs. Each run is
                        interpolated between recorded weights. The median
                        relative change per repair is applied to your starting
                        weight. Room conditions and equipment settings can vary.
                    </p>
                    {result.reports.length > 0 && (
                        <>
                            <h3 className="font-medium">
                                Reported unexpected results for this method
                            </h3>
                            {result.reports.map((report) => (
                                <p key={report.id}>
                                    {report.result} ·{' '}
                                    <Link
                                        className="underline"
                                        href={bible.show(report.id)}
                                    >
                                        {report.title}
                                    </Link>
                                </p>
                            ))}
                        </>
                    )}
                </section>
            )}
        </main>
    );
}
