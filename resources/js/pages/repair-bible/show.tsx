import { RepairBadges } from '@/components/repair-badges';
import { Head, Link } from '@inertiajs/react';
import {
    RepairAttemptDiscussion,
    type DiscussionProps,
} from '@/components/repair-attempt-discussion';
import * as bible from '@/routes/repair-bible';
import type { BibleCard, BibleSet } from './index';

type Attempt = {
    id: number;
    title: string;
    author: string;
    observedDamageHtml: string | null;
    materialsHtml: string | null;
    status: string | null;
    damageLabels: string[];
    outcomeHtml: string | null;
    html: string;
    attachments: { url: string; video: boolean }[];
};

function Markdown({ html }: { html: string }) {
    return (
        <div
            className="repair-markdown"
            dangerouslySetInnerHTML={{ __html: html }}
        />
    );
}

export default function Show({
    card,
    attempt,
    set,
    votes,
    comments,
    replies,
    commentCount,
}: DiscussionProps & {
    card: BibleCard | null;
    set: BibleSet;
    attempt: Attempt;
}) {
    return (
        <article className="max-w-3xl space-y-6 break-words">
            <Head title={attempt.title} />
            <nav className="flex flex-wrap gap-3 text-sm underline">
                <Link href={bible.index()}>Repair bible</Link>
                <Link href={bible.set(set.id)}>{set.name}</Link>
                {card && (
                    <span>
                        {card.name} {card.number}
                    </span>
                )}
            </nav>
            <header>
                <h1 className="text-3xl font-semibold">{attempt.title}</h1>
                <p className="text-muted-foreground">
                    By {attempt.author} · {set.context}
                </p>
                <RepairBadges {...attempt} />
            </header>
            {attempt.observedDamageHtml && (
                <section>
                    <h2 className="font-semibold">Observed damage</h2>
                    <Markdown html={attempt.observedDamageHtml} />
                </section>
            )}
            {attempt.materialsHtml && (
                <section>
                    <h2 className="font-semibold">
                        Tools, materials, and settings
                    </h2>
                    <Markdown html={attempt.materialsHtml} />
                </section>
            )}
            <section>
                <h2 className="text-xl font-semibold">Method</h2>
                <Markdown html={attempt.html} />
            </section>
            {attempt.outcomeHtml && (
                <section>
                    <h2 className="font-semibold">Outcome</h2>
                    <Markdown html={attempt.outcomeHtml} />
                </section>
            )}
            {attempt.attachments.length > 0 && (
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    {attempt.attachments.map((file, index) =>
                        file.video ? (
                            <video
                                key={file.url}
                                controls
                                preload="metadata"
                                src={file.url}
                                className="col-span-full max-h-96"
                            />
                        ) : (
                            <img
                                key={file.url}
                                alt={`Repair photo ${index + 1}`}
                                src={file.url}
                                className="bg-muted aspect-square w-full rounded-lg object-contain"
                            />
                        ),
                    )}
                </div>
            )}
            <RepairAttemptDiscussion
                attemptId={attempt.id}
                votes={votes}
                comments={comments}
                replies={replies}
                commentCount={commentCount}
            />
        </article>
    );
}
