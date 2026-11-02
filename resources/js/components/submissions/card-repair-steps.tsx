import { Form, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import {
    store,
    update,
    destroy,
} from '@/routes/submissions/cards/repair-steps';
import type { Card } from '@/types';

export default function CardRepairSteps({
    card,
    submission,
}: {
    card: Card;
    submission: { id: number };
}) {
    const slug = useCurrentTeamSlug();
    const path: [string, number, number] = [slug, submission.id, card.id];

    return (
        <section
            id="repair-steps"
            className="space-y-4 rounded-xl border p-4 md:p-6"
        >
            <div>
                <h2 className="text-lg font-semibold">Required repair steps</h2>
                <p className="text-muted-foreground text-sm">
                    List the specific work this card needs.
                </p>
            </div>
            <Form
                {...store.form(path)}
                resetOnSuccess
                className="flex flex-wrap gap-2"
            >
                {({ errors, processing }) => (
                    <>
                        <Input
                            name="description"
                            aria-label="Repair step"
                            placeholder="Fix Top Left Edge Lift"
                            maxLength={255}
                            required
                            className="min-w-48 flex-1"
                        />
                        <Button disabled={processing}>Add step</Button>
                        {errors.description && (
                            <p
                                role="alert"
                                className="text-destructive w-full text-sm"
                            >
                                {errors.description}
                            </p>
                        )}
                    </>
                )}
            </Form>
            {card.repairSteps.length === 0 ? (
                <p className="text-muted-foreground text-sm">
                    No repair steps yet.
                </p>
            ) : (
                <ul className="space-y-2">
                    {card.repairSteps.map((step) => (
                        <li
                            key={step.id}
                            className="flex items-center gap-3 rounded-md border p-3"
                        >
                            <input
                                type="checkbox"
                                aria-label={`Complete ${step.description}`}
                                checked={step.completedAt !== null}
                                onChange={(event) =>
                                    router.patch(
                                        update.url([...path, step.id]),
                                        { completed: event.target.checked },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                            <span
                                className={`flex-1 text-sm ${step.completedAt ? 'text-muted-foreground line-through' : ''}`}
                            >
                                {step.description}
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    router.delete(
                                        destroy.url([...path, step.id]),
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Remove
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
