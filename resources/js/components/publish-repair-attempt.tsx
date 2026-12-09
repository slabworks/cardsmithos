import { Form, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    RepairCardSearch,
    CardMatchPhoto,
    type RepairCardMatch,
} from '@/components/repair-card-search';
import {
    Dialog,
    DialogTrigger,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';
import * as bible from '@/routes/repair-bible';
import {
    RepairSetPicker,
    type SetOption,
} from '@/components/repair-set-picker';

export type DamageOption = { value: string; label: string };
export type WorksheetDraft = {
    id: number;
    version: number;
    title: string;
    materials: string;
    body: string;
    status: string;
    outcome: string | null;
    card: RepairCardMatch | null;
    readingCount: number;
    unexpectedCount: number;
};
export function PublishAttempt({
    draft,
    initialSetId = draft?.card?.set.id ?? null,
    setOptions,
    damageOptions,
}: {
    draft?: WorksheetDraft | null;
    initialSetId?: number | null;
    setOptions: SetOption[];
    damageOptions: DamageOption[];
}) {
    const { auth } = usePage().props;
    const [setId, setSetId] = useState<number | null>(initialSetId);
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState<RepairCardMatch | null>(
        draft?.card ?? null,
    );
    if (!auth.user)
        return (
            <Link className="underline" href={login()}>
                Log in to share a repair attempt
            </Link>
        );
    return (
        <Dialog
            defaultOpen={!!draft}
            onOpenChange={() => {
                setSetId(initialSetId);
                setSelected(draft?.card ?? null);
                setQuery('');
            }}
        >
            <DialogTrigger asChild>
                <Button>Share a repair attempt</Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Share a repair attempt</DialogTitle>
                    <DialogDescription>
                        Choose a set and optionally select a specific card
                        printing.
                    </DialogDescription>
                </DialogHeader>
                {!draft?.card && (
                    <RepairSetPicker
                        inline
                        setOptions={setOptions}
                        setId={setId}
                        onSelect={(id) => {
                            if (id !== setId) {
                                setSetId(id);
                                setSelected(null);
                                setQuery('');
                            }
                        }}
                    />
                )}
                {setId !== null && (
                    <Form
                        {...bible.publish.form(setId)}
                        className="mt-4 grid max-w-2xl gap-4"
                    >
                        {({ errors, processing, progress }) => (
                            <>
                                {draft && (
                                    <>
                                        <input
                                            type="hidden"
                                            name="source_card_id"
                                            value={draft.id}
                                        />
                                        <input
                                            type="hidden"
                                            name="worksheet_version"
                                            value={draft.version}
                                        />
                                        {(draft.readingCount > 0 ||
                                            draft.unexpectedCount > 0) && (
                                            <label className="flex items-start gap-2">
                                                <input
                                                    type="checkbox"
                                                    name="share_measurements"
                                                    value="1"
                                                />
                                                Include finish, starting weight,
                                                products, run settings,{' '}
                                                {draft.readingCount} weight
                                                readings and{' '}
                                                {draft.unexpectedCount}{' '}
                                                unexpected results in the public
                                                entry and measurement dataset.
                                            </label>
                                        )}
                                    </>
                                )}
                                <input
                                    type="hidden"
                                    name="catalog_card_id"
                                    value={selected?.id ?? ''}
                                />
                                {selected ? (
                                    <div className="flex items-center gap-3">
                                        <CardMatchPhoto card={selected} />
                                        <div>
                                            <strong>
                                                {selected.name}{' '}
                                                {selected.number}
                                            </strong>
                                            <p>
                                                {selected.set.name} ·{' '}
                                                {selected.set.context}
                                            </p>
                                            {!draft?.card && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setSelected(null)
                                                    }
                                                >
                                                    Change card
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ) : (
                                    <RepairCardSearch
                                        key={setId}
                                        setId={setId}
                                        label="Card (optional)"
                                        query={query}
                                        onQuery={setQuery}
                                        onSelect={(card) => {
                                            setSelected(card);
                                            setQuery('');
                                        }}
                                    />
                                )}
                                <label>
                                    Title
                                    <Input
                                        name="title"
                                        defaultValue={draft?.title ?? ''}
                                        required
                                        maxLength={180}
                                    />
                                </label>
                                <fieldset>
                                    <legend>Damage badges</legend>
                                    <div className="mt-1 flex flex-wrap gap-2">
                                        {damageOptions.map((option) => (
                                            <label
                                                key={option.value}
                                                className="has-checked:bg-accent cursor-pointer rounded-md border px-2 py-1 text-sm"
                                            >
                                                <input
                                                    className="mr-1"
                                                    type="checkbox"
                                                    name="damage_tags[]"
                                                    value={option.value}
                                                />
                                                {option.label}
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                                <label>
                                    Observed damage
                                    <Textarea
                                        name="observed_damage"
                                        maxLength={3000}
                                        placeholder="Describe the damage before repair"
                                    />
                                </label>
                                <label>
                                    Tools, materials, and settings
                                    <Textarea
                                        name="materials"
                                        defaultValue={draft?.materials ?? ''}
                                        maxLength={3000}
                                    />
                                </label>
                                <label>
                                    What did you try? (Markdown supported)
                                    <Textarea
                                        name="body"
                                        defaultValue={draft?.body ?? ''}
                                        rows={7}
                                        required
                                        maxLength={30000}
                                    />
                                </label>
                                <label>
                                    Result
                                    <select
                                        name="status"
                                        defaultValue={draft?.status ?? ''}
                                        className="bg-background block w-full rounded-md border p-2"
                                    >
                                        <option value="">Unreported</option>
                                        <option value="success">Success</option>
                                        <option value="failure">Failure</option>
                                    </select>
                                </label>
                                <label>
                                    Outcome notes
                                    <Textarea
                                        name="outcome"
                                        defaultValue={draft?.outcome ?? ''}
                                        maxLength={3000}
                                    />
                                </label>
                                <label>
                                    Photos and videos
                                    <Input
                                        type="file"
                                        multiple
                                        name="attachments[]"
                                        accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                                    />
                                    <span className="text-muted-foreground text-sm">
                                        Up to 6 files, 10 MB each.
                                    </span>
                                </label>
                                {Object.entries(errors).map(
                                    ([key, message]) => (
                                        <p
                                            key={key}
                                            role="alert"
                                            className="text-destructive"
                                        >
                                            {message}
                                        </p>
                                    ),
                                )}
                                {progress && (
                                    <progress
                                        aria-label="Uploading attachments"
                                        max={100}
                                        value={progress.percentage}
                                    />
                                )}
                                <Button
                                    className="justify-self-start"
                                    disabled={
                                        processing ||
                                        (!selected && !!query.trim())
                                    }
                                >
                                    Publish public attempt
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}
