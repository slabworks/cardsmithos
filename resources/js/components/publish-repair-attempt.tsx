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
export function PublishAttempt({
    initialSetId = null,
    setOptions,
    damageOptions,
}: {
    initialSetId?: number | null;
    setOptions: SetOption[];
    damageOptions: DamageOption[];
}) {
    const { auth } = usePage().props;
    const [setId, setSetId] = useState<number | null>(initialSetId);
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState<RepairCardMatch | null>(null);
    if (!auth.user)
        return (
            <Link className="underline" href={login()}>
                Log in to share a repair attempt
            </Link>
        );
    return (
        <Dialog
            onOpenChange={() => {
                setSetId(initialSetId);
                setSelected(null);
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
                {setId !== null && (
                    <Form
                        {...bible.publish.form(setId)}
                        className="mt-4 grid max-w-2xl gap-4"
                    >
                        {({ errors, processing, progress }) => (
                            <>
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
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    setSelected(null)
                                                }
                                            >
                                                Change card
                                            </Button>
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
                                        maxLength={3000}
                                    />
                                </label>
                                <label>
                                    What did you try? (Markdown supported)
                                    <Textarea
                                        name="body"
                                        rows={7}
                                        required
                                        maxLength={30000}
                                    />
                                </label>
                                <label>
                                    Result
                                    <select
                                        name="status"
                                        defaultValue=""
                                        className="bg-background block w-full rounded-md border p-2"
                                    >
                                        <option value="">Unreported</option>
                                        <option value="success">Success</option>
                                        <option value="failure">Failure</option>
                                    </select>
                                </label>
                                <label>
                                    Outcome notes
                                    <Textarea name="outcome" maxLength={3000} />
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
