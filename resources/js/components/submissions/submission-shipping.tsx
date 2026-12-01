import { Mail, MapPin, Pencil, Plus, Trash2, Truck } from 'lucide-react';
import { Link } from '@inertiajs/react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import Heading from '@/components/heading';
import FormDialog from '@/components/submissions/form-dialog';
import ShipmentFormFields from '@/components/submissions/shipment-form-fields';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDate, formatMoney } from '@/lib/format';
import { edit as editCustomer } from '@/routes/customers';
import { store as sendEmail } from '@/routes/customers/communications';
import {
    destroy as destroyShipment,
    store as storeShipment,
    update as updateShipment,
} from '@/routes/submissions/shipments';
import type { SubmissionWorkspaceProps } from '@/types';

type Props = Pick<
    SubmissionWorkspaceProps,
    | 'submission'
    | 'customer'
    | 'shipments'
    | 'shop'
    | 'shipmentDirections'
    | 'shipmentCarriers'
>;

export default function SubmissionShipping({
    submission,
    customer,
    shipments,
    shop,
    shipmentDirections,
    shipmentCarriers,
}: Props) {
    const slug = useCurrentTeamSlug();
    const ids: [string, number] = [slug, submission.id];
    const currency = shop.currency;
    const address = [
        customer.address_line,
        customer.address_city,
        customer.address_region,
        customer.address_postal_code,
        customer.address_country,
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading variant="small" title="Shipping and return" />
                <FormDialog
                    trigger={
                        <Button size="sm">
                            <Plus /> Add shipment
                        </Button>
                    }
                    form={storeShipment.form(ids)}
                    title="Add shipment"
                    submitLabel="Add"
                    className="sm:max-w-2xl"
                    fields={({ errors }) => (
                        <ShipmentFormFields
                            errors={errors}
                            shipmentDirections={shipmentDirections}
                            shipmentCarriers={shipmentCarriers}
                        />
                    )}
                />
            </div>
            <div className="bg-muted/40 flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3">
                <MapPin className="text-muted-foreground size-5" aria-hidden />
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-medium">
                        Customer mailing address
                    </p>
                    <p className="text-muted-foreground text-sm">
                        {address || 'No address on file.'}
                    </p>
                </div>
                <Button variant="ghost" size="sm" asChild>
                    <Link href={editCustomer([slug, customer.id])}>
                        Edit address
                    </Link>
                </Button>
            </div>
            {shipments.length === 0 ? (
                <EmptyState icon={Truck} title="No shipments yet" />
            ) : (
                <div className="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Direction</TableHead>
                                <TableHead>Carrier</TableHead>
                                <TableHead>Shipped</TableHead>
                                <TableHead className="text-right">
                                    Cost
                                </TableHead>
                                <TableHead className="w-20" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {shipments.map((shipment) => (
                                <TableRow key={shipment.id}>
                                    <TableCell>
                                        {shipment.directionLabel}
                                    </TableCell>
                                    <TableCell>
                                        {shipment.carrierLabel ?? '—'}
                                        {shipment.tracking_number ? (
                                            <span className="text-muted-foreground block font-mono text-xs">
                                                {shipment.tracking_number}
                                            </span>
                                        ) : null}
                                    </TableCell>
                                    <TableCell>
                                        {formatDate(shipment.shipped_at)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {formatMoney(shipment.amount, currency)}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            {shipment.direction ===
                                                'outbound' &&
                                                shipment.hasShipped &&
                                                shipment.tracking_number &&
                                                customer.email && (
                                                    <FormDialog
                                                        trigger={
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                            >
                                                                <Mail /> Email
                                                                tracking
                                                            </Button>
                                                        }
                                                        form={sendEmail.form([
                                                            slug,
                                                            customer.id,
                                                        ])}
                                                        title="Email return tracking?"
                                                        description={`Send tracking number ${shipment.tracking_number} and the customer portal link to ${customer.email}.`}
                                                        submitLabel="Send email"
                                                        fields={({
                                                            errors,
                                                        }) => (
                                                            <>
                                                                <input
                                                                    type="hidden"
                                                                    name="submission_id"
                                                                    value={
                                                                        submission.id
                                                                    }
                                                                />
                                                                <input
                                                                    type="hidden"
                                                                    name="type"
                                                                    value="shipped"
                                                                />
                                                                <input
                                                                    type="hidden"
                                                                    name="tracking_number"
                                                                    value={
                                                                        shipment.tracking_number ??
                                                                        ''
                                                                    }
                                                                />
                                                                {Object.values(
                                                                    errors,
                                                                ).map(
                                                                    (error) => (
                                                                        <p
                                                                            key={
                                                                                error
                                                                            }
                                                                            role="alert"
                                                                            className="text-destructive text-sm"
                                                                        >
                                                                            {
                                                                                error
                                                                            }
                                                                        </p>
                                                                    ),
                                                                )}
                                                            </>
                                                        )}
                                                    />
                                                )}
                                            <FormDialog
                                                trigger={
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label="Edit shipment"
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                }
                                                form={updateShipment.form([
                                                    slug,
                                                    submission.id,
                                                    shipment.id,
                                                ])}
                                                title="Edit shipment"
                                                submitLabel="Save"
                                                className="sm:max-w-2xl"
                                                fields={({ errors }) => (
                                                    <ShipmentFormFields
                                                        shipment={shipment}
                                                        errors={errors}
                                                        shipmentDirections={
                                                            shipmentDirections
                                                        }
                                                        shipmentCarriers={
                                                            shipmentCarriers
                                                        }
                                                    />
                                                )}
                                            />
                                            <ConfirmDeleteDialog
                                                form={destroyShipment.form([
                                                    slug,
                                                    submission.id,
                                                    shipment.id,
                                                ])}
                                                title="Delete shipment?"
                                                description="The shipping total will be recalculated."
                                            >
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Delete shipment"
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </ConfirmDeleteDialog>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </section>
    );
}
