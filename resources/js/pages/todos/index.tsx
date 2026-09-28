import { Form, Head, router } from '@inertiajs/react';
import { ListTodo, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ConfirmDeleteDialog from '@/components/confirm-delete-dialog';
import EmptyState from '@/components/empty-state';
import FormField from '@/components/form-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { useCurrentTeamSlug } from '@/hooks/use-current-team';
import { formatCalendarDate } from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, index, store, update } from '@/routes/todos';
import type { Todo } from '@/types';

type Props = {
    todos: Todo[];
};

type ReminderMode = 'none' | 'on_date' | 'days_before';

export default function TodosIndex({ todos }: Props) {
    const slug = useCurrentTeamSlug();
    const [scheduleKey, setScheduleKey] = useState(0);
    const open = todos.filter((todo) => !todo.completed);
    const completed = todos.filter((todo) => todo.completed);
    const overdue = open.filter((todo) => todo.overdue);
    const upcoming = open.filter((todo) => todo.dueOn && !todo.overdue);
    const undated = open.filter((todo) => !todo.dueOn);
    const hasDates = overdue.length > 0 || upcoming.length > 0;

    return (
        <>
            <Head title="To-dos" />

            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="To-dos"
                    description="Shop reminders. Add a due date, and optionally an email on a day you choose or a few days before it's due."
                />

                <Form
                    {...store.form(slug)}
                    resetOnSuccess
                    onSuccess={() => setScheduleKey((key) => key + 1)}
                    options={{ preserveScroll: true }}
                    className="max-w-2xl space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="flex flex-col gap-2">
                                <div className="flex gap-2">
                                    <Input
                                        name="body"
                                        placeholder="My todo item"
                                        aria-label="New to-do"
                                        maxLength={500}
                                        required
                                        className="flex-1"
                                    />
                                    <Button type="submit" disabled={processing}>
                                        Add
                                    </Button>
                                </div>
                                <InputError message={errors.body} />
                            </div>
                            <TodoScheduleFields
                                key={scheduleKey}
                                idPrefix="new"
                                errors={errors}
                            />
                        </>
                    )}
                </Form>

                {todos.length === 0 ? (
                    <EmptyState
                        icon={ListTodo}
                        title="Nothing on the list"
                        description="Add a reminder when something still needs doing."
                    />
                ) : (
                    <div className="flex max-w-2xl flex-col gap-6">
                        {open.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                Nothing left open.
                            </p>
                        ) : hasDates ? (
                            <>
                                {overdue.length > 0 ? (
                                    <TodoSection
                                        title="Overdue"
                                        todos={overdue}
                                        slug={slug}
                                    />
                                ) : null}
                                {upcoming.length > 0 ? (
                                    <TodoSection
                                        title="Upcoming"
                                        todos={upcoming}
                                        slug={slug}
                                    />
                                ) : null}
                                {undated.length > 0 ? (
                                    <TodoSection
                                        title="No date"
                                        todos={undated}
                                        slug={slug}
                                    />
                                ) : null}
                            </>
                        ) : (
                            <TodoSection
                                title="Open"
                                todos={undated}
                                slug={slug}
                            />
                        )}
                        {completed.length > 0 ? (
                            <TodoSection
                                title="Completed"
                                todos={completed}
                                slug={slug}
                            />
                        ) : null}
                    </div>
                )}
            </div>
        </>
    );
}

function TodoScheduleFields({
    todo,
    idPrefix,
    errors,
}: {
    todo?: Todo;
    idPrefix: string;
    errors: Record<string, string>;
}) {
    const [mode, setMode] = useState<ReminderMode>(reminderMode(todo));

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <FormField
                id={`${idPrefix}-due-on`}
                label="Due date"
                error={errors.due_on}
                hint="Optional"
            >
                <Input
                    id={`${idPrefix}-due-on`}
                    name="due_on"
                    type="date"
                    defaultValue={todo?.dueOn ?? ''}
                />
            </FormField>
            <FormField
                id={`${idPrefix}-reminder-mode`}
                label="Email reminder"
                error={errors.reminder_mode}
                hint="Emails whoever added the to-do."
            >
                <NativeSelect
                    id={`${idPrefix}-reminder-mode`}
                    name="reminder_mode"
                    value={mode}
                    onChange={(event) =>
                        setMode(event.target.value as ReminderMode)
                    }
                >
                    <option value="none">No email</option>
                    <option value="on_date">On a date</option>
                    <option value="days_before">Days before it's due</option>
                </NativeSelect>
            </FormField>
            {mode === 'on_date' ? (
                <FormField
                    id={`${idPrefix}-remind-on`}
                    label="Email on"
                    error={errors.remind_on}
                >
                    <Input
                        id={`${idPrefix}-remind-on`}
                        name="remind_on"
                        type="date"
                        required
                        defaultValue={todo?.remindOn ?? ''}
                    />
                </FormField>
            ) : null}
            {mode === 'days_before' ? (
                <FormField
                    id={`${idPrefix}-remind-days`}
                    label="Days before"
                    error={errors.remind_days_before}
                    hint="0 emails you on the due date."
                >
                    <Input
                        id={`${idPrefix}-remind-days`}
                        name="remind_days_before"
                        type="number"
                        min={0}
                        max={365}
                        step={1}
                        required
                        defaultValue={todo?.remindDaysBefore ?? 1}
                    />
                </FormField>
            ) : null}
        </div>
    );
}

function reminderMode(todo?: Todo): ReminderMode {
    if (!todo) {
        return 'none';
    }

    if (todo.remindDaysBefore !== null) {
        return 'days_before';
    }

    if (todo.remindOn) {
        return 'on_date';
    }

    return 'none';
}

function dueLabel(todo: Todo): string | null {
    if (!todo.dueOn) {
        return null;
    }

    const date = formatCalendarDate(todo.dueOn);

    if (todo.completed) {
        return `Due ${date}`;
    }

    if (todo.overdue) {
        return `Overdue · ${date}`;
    }

    if (todo.dueToday) {
        return 'Due today';
    }

    return `Due ${date}`;
}

function reminderLabel(todo: Todo): string | null {
    if (todo.remindDaysBefore !== null && todo.remindOn) {
        const when =
            todo.remindDaysBefore === 0
                ? 'Email on the due date'
                : todo.remindDaysBefore === 1
                  ? 'Email 1 day before'
                  : `Email ${todo.remindDaysBefore} days before`;

        return withSent(todo, `${when} (${formatCalendarDate(todo.remindOn)})`);
    }

    if (todo.remindOn) {
        return withSent(todo, `Email ${formatCalendarDate(todo.remindOn)}`);
    }

    return null;
}

function withSent(todo: Todo, label: string): string {
    return todo.reminderSent ? `${label} · sent` : label;
}

function TodoSection({
    title,
    todos,
    slug,
}: {
    title: string;
    todos: Todo[];
    slug: string;
}) {
    return (
        <section className="space-y-2">
            <h3 className="text-sm font-medium">
                {title}
                <span className="text-muted-foreground ml-2 font-normal">
                    {todos.length}
                </span>
            </h3>
            <ul className="divide-y rounded-xl border">
                {todos.map((todo) => (
                    <TodoRow key={todo.id} todo={todo} slug={slug} />
                ))}
            </ul>
        </section>
    );
}

function TodoRow({ todo, slug }: { todo: Todo; slug: string }) {
    const [editing, setEditing] = useState(false);
    const due = dueLabel(todo);
    const reminder = reminderLabel(todo);

    function toggle(checked: boolean | 'indeterminate') {
        router.patch(
            update.url([slug, todo.id]),
            { completed: checked === true },
            { preserveScroll: true },
        );
    }

    return (
        <li className="flex items-start gap-3 px-4 py-3">
            <Checkbox
                checked={todo.completed}
                onCheckedChange={toggle}
                aria-label={
                    todo.completed
                        ? `Reopen “${todo.body}”`
                        : `Mark “${todo.body}” done`
                }
                className="mt-0.5"
            />
            <div className="min-w-0 flex-1">
                {editing ? (
                    <Form
                        {...update.form.patch([slug, todo.id])}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setEditing(false)}
                        className="flex flex-col gap-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="flex flex-col gap-2">
                                    <div className="flex gap-2">
                                        <Input
                                            name="body"
                                            defaultValue={todo.body}
                                            aria-label="To-do"
                                            maxLength={500}
                                            autoFocus
                                            required
                                            className="flex-1"
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            Save
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => setEditing(false)}
                                        >
                                            Cancel
                                        </Button>
                                    </div>
                                    <InputError message={errors.body} />
                                </div>
                                <TodoScheduleFields
                                    todo={todo}
                                    idPrefix={`todo-${todo.id}`}
                                    errors={errors}
                                />
                            </>
                        )}
                    </Form>
                ) : (
                    <div className="flex flex-col gap-1">
                        <button
                            type="button"
                            onClick={() => setEditing(true)}
                            aria-label={`Edit “${todo.body}”`}
                            className={cn(
                                'w-full text-left text-sm',
                                todo.completed &&
                                    'text-muted-foreground line-through',
                            )}
                        >
                            {todo.body}
                        </button>
                        {due ? (
                            <p
                                className={cn(
                                    'text-xs',
                                    todo.overdue
                                        ? 'text-destructive'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {due}
                            </p>
                        ) : null}
                        {reminder ? (
                            <p className="text-muted-foreground text-xs">
                                {reminder}
                            </p>
                        ) : null}
                    </div>
                )}
            </div>
            <ConfirmDeleteDialog
                form={destroy.form([slug, todo.id])}
                title="Delete to-do?"
                description={`“${todo.body}” will be removed.`}
            >
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`Delete “${todo.body}”`}
                >
                    <Trash2 />
                </Button>
            </ConfirmDeleteDialog>
        </li>
    );
}

TodosIndex.layout = (props: { currentTeam: { slug: string } }) => ({
    breadcrumbs: [{ title: 'To-dos', href: index(props.currentTeam.slug) }],
});
