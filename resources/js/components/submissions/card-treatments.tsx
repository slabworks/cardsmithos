import { useForm } from '@inertiajs/react';
import FormField from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import TreatmentWorksheet from './treatment-worksheet';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatDuration } from '@/lib/format';
import { update } from '@/routes/submissions/cards/treatments';
import type { Card, CardTreatment, SubmissionSummary } from '@/types';

type Props = {
    card: Card;
    submission: SubmissionSummary;
    now: number | null;
};

function dateTime(value: string) {
    return new Date(value).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export function reminderLabel(treatment: CardTreatment, now: number | null) {
    if (!treatment.remindAt) return 'No reminder';
    if (now !== null && new Date(treatment.remindAt).getTime() <= now)
        return 'Reminder due — check card';
    return `Reminder ${dateTime(treatment.remindAt)}`;
}

export default function CardTreatments({ card, submission, now }: Props) {
    const active = card.treatments.find(
        (treatment) => !treatment.endedAt && treatment.stage !== 'technique',
    );
    return (
        <TreatmentEditor
            key={active?.id ?? 'none'}
            card={card}
            submission={submission}
            now={now}
        />
    );
}

function TreatmentEditor({ card, submission, now }: Props) {
    const slug = useCurrentTeamSlug();
    const active = card.treatments.find(
        (treatment) => !treatment.endedAt && treatment.stage !== 'technique',
    );
    const reminderForm = useForm({
        action: 'reschedule',
        reminder_minutes: '',
    });
    const canStart =
        submission.waiverSigned &&
        ['pending', 'in_progress'].includes(card.status) &&
        ['pending', 'in_progress'].includes(submission.status);
    const changeTreatment = (action: string) => {
        if (!active) return;
        reminderForm.transform((data) => ({ ...data, action }));
        reminderForm.patch(
            update.url([slug, submission.id, card.id, active.id]),
            {
                preserveScroll: true,
                onSuccess: () => reminderForm.reset(),
            },
        );
    };

    return (
        <div className="space-y-6">
            <TreatmentWorksheet
                key={card.id + '-' + (card.treatmentWorksheet?.version ?? 0)}
                card={card}
                submission={submission}
                editable={canStart}
                now={now}
            />
            {active && (
                <section
                    className="space-y-3 rounded-lg border p-4"
                    aria-label="Active treatment"
                >
                    <div>
                        <h3 className="font-medium">{active.stageLabel}</h3>
                        <p className="text-muted-foreground text-sm">
                            Started {dateTime(active.startedAt)} ·{' '}
                            {active.startedBy ?? 'Former teammate'}
                        </p>
                        <p className="text-sm">{reminderLabel(active, now)}</p>
                        {active.reminderSentAt && (
                            <p className="text-muted-foreground text-xs">
                                Reminder emailed{' '}
                                {dateTime(active.reminderSentAt)}
                            </p>
                        )}
                        {active.notes && (
                            <p className="mt-2 text-sm whitespace-pre-wrap">
                                {active.notes}
                            </p>
                        )}
                    </div>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            changeTreatment('reschedule');
                        }}
                        className="space-y-3"
                    >
                        <ReminderDuration
                            id={`reschedule-${card.id}`}
                            value={reminderForm.data.reminder_minutes}
                            onChange={(value) =>
                                reminderForm.setData('reminder_minutes', value)
                            }
                            error={reminderForm.errors.reminder_minutes}
                        />
                        <p className="text-muted-foreground text-xs">
                            Sets a new reminder from now. Email goes to{' '}
                            {active.startedBy ??
                                'the teammate who started this stage'}
                            .
                        </p>
                        <InputError message={reminderForm.errors.action} />
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                variant="outline"
                                size="sm"
                                disabled={reminderForm.processing}
                            >
                                Set another reminder
                            </Button>
                            {active.remindAt && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    disabled={reminderForm.processing}
                                    onClick={() =>
                                        changeTreatment('cancel_reminder')
                                    }
                                >
                                    Cancel reminder
                                </Button>
                            )}
                            <Button
                                type="button"
                                size="sm"
                                disabled={reminderForm.processing}
                                onClick={() => changeTreatment('finish')}
                            >
                                Finish treatment
                            </Button>
                        </div>
                    </form>
                </section>
            )}

            {card.treatments.length > 0 && (
                <section className="space-y-3" aria-label="Treatment history">
                    <h3 className="font-medium">Treatment history</h3>
                    <ol className="space-y-3">
                        {card.treatments.map((treatment) => (
                            <li
                                key={treatment.id}
                                className="border-l-2 pl-3 text-sm"
                            >
                                <p className="font-medium">
                                    {treatment.stageLabel} ·{' '}
                                    {treatment.endedAt
                                        ? formatDuration(
                                              Math.max(
                                                  1,
                                                  (new Date(
                                                      treatment.endedAt,
                                                  ).getTime() -
                                                      new Date(
                                                          treatment.startedAt,
                                                      ).getTime()) /
                                                      1000,
                                              ),
                                          )
                                        : 'Active'}
                                </p>
                                <p className="text-muted-foreground text-xs">
                                    {dateTime(treatment.startedAt)} →{' '}
                                    {treatment.endedAt
                                        ? dateTime(treatment.endedAt)
                                        : 'Now'}
                                </p>
                                <p className="text-muted-foreground text-xs">
                                    {treatment.startedBy ?? 'Former teammate'}
                                </p>
                                {treatment.notes && (
                                    <p className="whitespace-pre-wrap">
                                        {treatment.notes}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ol>
                </section>
            )}
        </div>
    );
}

function ReminderDuration({
    id,
    value,
    onChange,
    error,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    const total = Number(value) || 0;
    return (
        <fieldset className="space-y-2">
            <legend className="text-sm font-medium">Remind me in</legend>
            <div className="flex gap-3">
                <FormField id={`${id}-hours`} label="Hours">
                    <Input
                        id={`${id}-hours`}
                        type="number"
                        min={0}
                        max={720}
                        value={Math.floor(total / 60)}
                        onChange={(event) => {
                            const next =
                                Number(event.target.value) * 60 + (total % 60);
                            onChange(next ? String(next) : '');
                        }}
                    />
                </FormField>
                <FormField id={`${id}-minutes`} label="Minutes">
                    <Input
                        id={`${id}-minutes`}
                        type="number"
                        min={0}
                        max={59}
                        value={total % 60}
                        onChange={(event) => {
                            const next =
                                Math.floor(total / 60) * 60 +
                                Number(event.target.value);
                            onChange(next ? String(next) : '');
                        }}
                    />
                </FormField>
            </div>
            <InputError message={error} />
        </fieldset>
    );
}
