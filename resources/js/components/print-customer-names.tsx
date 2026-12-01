import { WhenVisible } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

type Customer = { id: number; name: string };

export default function PrintCustomerNames({
    customers = [],
    disabled,
}: {
    customers?: Customer[];
    disabled: boolean;
}) {
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [error, setError] = useState('');
    const filtered = customers.filter((customer) =>
        customer.name
            .toLocaleLowerCase()
            .includes(search.trim().toLocaleLowerCase()),
    );
    const selectedCustomers = customers.filter((customer) =>
        selected.has(customer.id),
    );

    function printNames() {
        const printWindow = window.open('', '_blank');
        if (!printWindow) {
            setError('Allow pop-ups for this site, then try printing again.');
            return;
        }
        setError('');
        printWindow.document.write(`<!doctype html>
            <html><head><title>Customer names</title><style>
                @page { margin: 0.5in; }
                * { box-sizing: border-box; }
                body { margin: 0; color: #000; background: #fff; font-family: Arial, sans-serif; }
                .toolbar { margin-bottom: 20px; }
                .labels { display: grid; grid-template-columns: repeat(5, 1.5in); width: 7.5in; }
                .label { width: 1.5in; height: 1in; border: 0.5pt dashed #aaa; padding: 0.08in;
                    display: flex; align-items: center; justify-content: center; text-align: center;
                    font-size: 14pt; font-weight: 700; overflow-wrap: anywhere; break-inside: avoid; }
                @media print { .toolbar { display: none; } }
            </style></head><body><div class="toolbar">
                <p>Labels: 1.5 × 1 inch. Print at 100% / actual size with headers and footers off.</p>
                <button type="button">Print labels</button>
            </div><div class="labels"></div></body></html>`);
        printWindow.document.close();
        const grid = printWindow.document.querySelector('.labels')!;
        selectedCustomers.forEach((customer) => {
            const label = printWindow.document.createElement('div');
            label.className = 'label';
            label.textContent = customer.name;
            grid.append(label);
        });
        // Keep unusually long names inside the cut lines without truncating them.
        grid.querySelectorAll<HTMLElement>('.label').forEach((label) => {
            let fontSize = 14;
            while (label.scrollHeight > label.clientHeight && fontSize > 1) {
                fontSize -= 0.5;
                label.style.fontSize = `${fontSize}pt`;
            }
        });
        printWindow.document.querySelector('button')!.onclick = () =>
            printWindow.print();
        printWindow.focus();
        printWindow.print();
    }

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline" disabled={disabled}>
                    <Printer /> Print Customer Names
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Print Customer Names</DialogTitle>
                    <DialogDescription>
                        Select customers for 1.5 inch wide × 1 inch high labels,
                        with cut lines. Print at 100% / actual size with headers
                        and footers off.
                    </DialogDescription>
                </DialogHeader>
                <Input
                    aria-label="Search customers to print"
                    placeholder="Search customer names"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />
                <div className="flex items-center justify-between gap-2">
                    <Button
                        variant="ghost"
                        size="sm"
                        disabled={filtered.length === 0}
                        onClick={() =>
                            setSelected(
                                new Set([
                                    ...selected,
                                    ...filtered.map((customer) => customer.id),
                                ]),
                            )
                        }
                    >
                        Select {search.trim() ? 'matches' : 'all'}
                    </Button>
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setSelected(new Set())}
                    >
                        Clear selection
                    </Button>
                </div>
                <WhenVisible
                    data="printCustomers"
                    fallback={<p role="status">Loading customer names…</p>}
                >
                    <div className="max-h-72 overflow-y-auto rounded-md border">
                        {filtered.map((customer) => (
                            <label
                                key={customer.id}
                                className="hover:bg-muted/50 flex cursor-pointer items-center gap-3 border-b p-3 last:border-b-0"
                            >
                                <Checkbox
                                    checked={selected.has(customer.id)}
                                    onCheckedChange={(checked) => {
                                        setSelected((previous) => {
                                            const next = new Set(previous);
                                            if (checked === true) {
                                                next.add(customer.id);
                                            } else {
                                                next.delete(customer.id);
                                            }
                                            return next;
                                        });
                                    }}
                                />
                                <span className="min-w-0 break-words">
                                    {customer.name}
                                </span>
                            </label>
                        ))}
                        {filtered.length === 0 && (
                            <p className="text-muted-foreground p-4 text-sm">
                                No customers match.
                            </p>
                        )}
                    </div>
                </WhenVisible>
                {error && (
                    <p role="alert" className="text-destructive text-sm">
                        {error}
                    </p>
                )}
                <DialogFooter className="items-center sm:justify-between">
                    <span
                        aria-live="polite"
                        className="text-muted-foreground text-sm"
                    >
                        {selectedCustomers.length} selected
                    </span>
                    <Button
                        disabled={selectedCustomers.length === 0}
                        onClick={printNames}
                    >
                        <Printer /> Print labels
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
