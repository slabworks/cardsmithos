import { Head, Link, usePage } from '@inertiajs/react';
import { Download, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import {
    Card as CardPanel,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatMoney } from '@/lib/format';
import { index, show } from '@/routes/submissions';
import { create, store } from '@/routes/submissions/invoice';
import type { CustomerSummary, InvoiceItem, SubmissionSummary } from '@/types';

type Props = {
    submission: SubmissionSummary;
    customer: CustomerSummary;
    defaults: {
        invoice_number: string;
        issued_at: string;
        items: InvoiceItem[];
        shipping: number;
        packaging: number;
        handling: number;
        tax_rate: number;
    };
    shop: {
        logoUrl: string | null;
        name: string;
        currency: string;
        contactEmail: string | null;
    };
};

type Row = InvoiceItem & { key: number };

/**
 * A plain HTML form: the response is a PDF download, so Inertia must not handle it.
 */
export default function InvoicesCreate({
    submission,
    customer,
    defaults,
    shop,
}: Props) {
    const slug = useCurrentTeamSlug();
    const { csrfToken } = usePage().props;
    const [rows, setRows] = useState<Row[]>(() =>
        defaults.items.length
            ? defaults.items.map((item, key) => ({ ...item, key }))
            : [{ key: 0, description: '', quantity: 1, unit_price: 0 }],
    );
    const [shipping, setShipping] = useState(defaults.shipping);
    const [packaging, setPackaging] = useState(defaults.packaging);
    const [handling, setHandling] = useState(defaults.handling);
    const [taxRate, setTaxRate] = useState(defaults.tax_rate);

    const itemsTotal = rows.reduce(
        (sum, row) => sum + Number(row.quantity) * Number(row.unit_price),
        0,
    );
    const subtotal =
        itemsTotal + Number(shipping) + Number(packaging) + Number(handling);
    const tax =
        ((itemsTotal + Number(packaging) + Number(handling)) *
            Number(taxRate)) /
        100;
    const total = subtotal + tax;

    const updateRow = (key: number, patch: Partial<InvoiceItem>) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, ...patch } : row,
            ),
        );

    const addRow = () =>
        setRows((current) => [
            ...current,
            {
                key: (current.at(-1)?.key ?? 0) + 1,
                description: '',
                quantity: 1,
                unit_price: 0,
            },
        ]);

    const removeRow = (key: number) =>
        setRows((current) =>
            current.length > 1
                ? current.filter((row) => row.key !== key)
                : current,
        );

    return (
        <>
            <Head title={`Invoice for submission #${submission.id}`} />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Invoice"
                    description={`Submission #${submission.id} · ${customer.name}. Generates a PDF; nothing is saved.`}
                />

                <form
                    method="post"
                    action={store.url([slug, submission.id])}
                    className="grid gap-6 lg:grid-cols-3"
                >
                    <input type="hidden" name="_token" value={csrfToken} />

                    <div className="space-y-6 lg:col-span-2">
                        <CardPanel>
                            <CardHeader>
                                <CardTitle>Header</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-3">
                                <FormField
                                    id="invoice_number"
                                    label="Invoice number"
                                >
                                    <Input
                                        id="invoice_number"
                                        name="invoice_number"
                                        defaultValue={defaults.invoice_number}
                                    />
                                </FormField>
                                <FormField id="issued_at" label="Issued">
                                    <Input
                                        id="issued_at"
                                        name="issued_at"
                                        type="date"
                                        defaultValue={defaults.issued_at}
                                    />
                                </FormField>
                                <FormField id="due_at" label="Due">
                                    <Input
                                        id="due_at"
                                        name="due_at"
                                        type="date"
                                    />
                                </FormField>
                            </CardContent>
                        </CardPanel>

                        <CardPanel>
                            <CardHeader className="flex-row items-center justify-between">
                                <CardTitle>Line items</CardTitle>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addRow}
                                >
                                    <Plus /> Add line
                                </Button>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Description</TableHead>
                                            <TableHead className="w-24">
                                                Qty
                                            </TableHead>
                                            <TableHead className="w-32">
                                                Unit price
                                            </TableHead>
                                            <TableHead className="w-28 text-right">
                                                Total
                                            </TableHead>
                                            <TableHead className="w-10" />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {rows.map((row, position) => (
                                            <TableRow key={row.key}>
                                                <TableCell>
                                                    <Input
                                                        name={`items[${position}][description]`}
                                                        required
                                                        value={row.description}
                                                        onChange={(event) =>
                                                            updateRow(row.key, {
                                                                description:
                                                                    event.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        name={`items[${position}][quantity]`}
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        required
                                                        value={row.quantity}
                                                        onChange={(event) =>
                                                            updateRow(row.key, {
                                                                quantity:
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ),
                                                            })
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell>
                                                    <Input
                                                        name={`items[${position}][unit_price]`}
                                                        type="number"
                                                        min="0"
                                                        step="0.01"
                                                        required
                                                        value={row.unit_price}
                                                        onChange={(event) =>
                                                            updateRow(row.key, {
                                                                unit_price:
                                                                    Number(
                                                                        event
                                                                            .target
                                                                            .value,
                                                                    ),
                                                            })
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {formatMoney(
                                                        Number(row.quantity) *
                                                            Number(
                                                                row.unit_price,
                                                            ),
                                                        shop.currency,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Remove line"
                                                        disabled={
                                                            rows.length === 1
                                                        }
                                                        onClick={() =>
                                                            removeRow(row.key)
                                                        }
                                                    >
                                                        <Trash2 />
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </CardPanel>

                        <CardPanel>
                            <CardHeader>
                                <CardTitle>Extras and tax</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-4">
                                <FormField id="shipping" label="Shipping">
                                    <Input
                                        id="shipping"
                                        name="shipping"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={shipping}
                                        onChange={(event) =>
                                            setShipping(
                                                Number(event.target.value),
                                            )
                                        }
                                    />
                                </FormField>
                                <FormField id="packaging" label="Packaging">
                                    <Input
                                        id="packaging"
                                        name="packaging"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={packaging}
                                        onChange={(event) =>
                                            setPackaging(
                                                Number(event.target.value),
                                            )
                                        }
                                    />
                                </FormField>
                                <FormField id="handling" label="Handling">
                                    <Input
                                        id="handling"
                                        name="handling"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={handling}
                                        onChange={(event) =>
                                            setHandling(
                                                Number(event.target.value),
                                            )
                                        }
                                    />
                                </FormField>
                                <FormField id="tax_rate" label="Tax (%)">
                                    <Input
                                        id="tax_rate"
                                        name="tax_rate"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        value={taxRate}
                                        onChange={(event) =>
                                            setTaxRate(
                                                Number(event.target.value),
                                            )
                                        }
                                    />
                                </FormField>
                                <FormField
                                    id="notes"
                                    label="Notes"
                                    className="sm:col-span-4"
                                >
                                    <Textarea
                                        id="notes"
                                        name="notes"
                                        rows={3}
                                        placeholder="Payment instructions, thank-you note…"
                                    />
                                </FormField>
                            </CardContent>
                        </CardPanel>
                    </div>

                    <div className="space-y-6">
                        <CardPanel>
                            <CardHeader>
                                <CardTitle>Summary</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <dl className="space-y-1 text-sm">
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">
                                            Items
                                        </dt>
                                        <dd>
                                            {formatMoney(
                                                itemsTotal,
                                                shop.currency,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">
                                            Extras
                                        </dt>
                                        <dd>
                                            {formatMoney(
                                                Number(shipping) +
                                                    Number(packaging) +
                                                    Number(handling),
                                                shop.currency,
                                            )}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">
                                            Tax ({taxRate}%)
                                        </dt>
                                        <dd>
                                            {formatMoney(tax, shop.currency)}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between border-t pt-1 text-base font-medium">
                                        <dt>Total</dt>
                                        <dd>
                                            {formatMoney(total, shop.currency)}
                                        </dd>
                                    </div>
                                </dl>
                                <div className="flex flex-col gap-2">
                                    <Button type="submit">
                                        <Download /> Download PDF
                                    </Button>
                                    <Button variant="ghost" asChild>
                                        <Link
                                            href={
                                                show.url([
                                                    slug,
                                                    submission.id,
                                                ]) + '#billing'
                                            }
                                        >
                                            Back to submission
                                        </Link>
                                    </Button>
                                </div>
                            </CardContent>
                        </CardPanel>

                        <CardPanel>
                            <CardHeader>
                                <CardTitle>Bill to</CardTitle>
                            </CardHeader>
                            <CardContent className="text-sm">
                                <p className="font-medium">{customer.name}</p>
                                {customer.email ? (
                                    <p>{customer.email}</p>
                                ) : null}
                                {customer.address_line ? (
                                    <p className="text-muted-foreground mt-2">
                                        {customer.address_line}
                                        <br />
                                        {[
                                            customer.address_city,
                                            customer.address_region,
                                            customer.address_postal_code,
                                        ]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </p>
                                ) : null}
                                <p className="text-muted-foreground mt-3 text-xs">
                                    {shop.logoUrl && (
                                        <img
                                            alt=""
                                            src={shop.logoUrl}
                                            className="mb-2 h-10 max-w-32 object-contain"
                                        />
                                    )}
                                    From {shop.name}
                                    {shop.contactEmail
                                        ? ` · ${shop.contactEmail}`
                                        : ''}
                                </p>
                            </CardContent>
                        </CardPanel>
                    </div>
                </form>
            </div>
        </>
    );
}

InvoicesCreate.layout = (props: {
    currentTeam: { slug: string };
    submission: SubmissionSummary;
}) => ({
    breadcrumbs: [
        { title: 'Submissions', href: index(props.currentTeam.slug) },
        {
            title: `#${props.submission.id}`,
            href:
                show.url([props.currentTeam.slug, props.submission.id]) +
                '#billing',
        },
        {
            title: 'Invoice',
            href: create([props.currentTeam.slug, props.submission.id]),
        },
    ],
});
