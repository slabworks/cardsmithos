import { Link, type InertiaLinkProps } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { TableCell } from '@/components/ui/table';

type OpenHref = {
    href: NonNullable<InertiaLinkProps['href']>;
};

export function OpenButton({ href }: OpenHref) {
    return (
        <Button variant="outline" size="sm" asChild>
            <Link href={href}>Open</Link>
        </Button>
    );
}

export default function TableOpenCell({ href }: OpenHref) {
    return (
        <TableCell className="text-right">
            <OpenButton href={href} />
        </TableCell>
    );
}
