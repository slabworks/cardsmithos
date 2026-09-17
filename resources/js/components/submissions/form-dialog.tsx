import { Form } from '@inertiajs/react';
import type { PropsWithChildren, ReactNode } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

type FormAttributes = { action: string; method: 'post' | 'get' } & Record<
    string,
    unknown
>;

type Props = PropsWithChildren<{
    trigger: ReactNode;
    form: FormAttributes;
    title: string;
    description?: string;
    submitLabel: string;
    className?: string;
    /** Called once the request succeeds; the dialog closes automatically. */
    onSuccess?: () => void;
    /** Render-prop body so fields can read validation errors. */
    fields: (bag: { errors: Record<string, string> }) => ReactNode;
    /** Content outside the form, such as photo uploads that should not close the dialog. */
    extra?: ReactNode;
}>;

/**
 * Dialog wrapping an Inertia <Form> for the inline sub-resources on a submission.
 */
export default function FormDialog({
    trigger,
    form,
    title,
    description,
    submitLabel,
    className,
    onSuccess,
    fields,
    extra,
}: Props) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className={className}>
                <Form
                    {...form}
                    className="space-y-6"
                    options={{ preserveScroll: true }}
                    onSuccess={() => {
                        setOpen(false);
                        onSuccess?.();
                    }}
                >
                    {({ errors, processing }) => (
                        <>
                            <DialogHeader>
                                <DialogTitle>{title}</DialogTitle>
                                {description ? (
                                    <DialogDescription>
                                        {description}
                                    </DialogDescription>
                                ) : null}
                            </DialogHeader>
                            {fields({ errors })}
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary" type="button">
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    {submitLabel}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
                {extra}
            </DialogContent>
        </Dialog>
    );
}
