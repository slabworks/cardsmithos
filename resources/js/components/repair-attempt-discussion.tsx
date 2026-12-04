import { Form, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ThumbsDown, ThumbsUp } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Pagination } from '@/components/pagination';
import { login } from '@/routes';
import { comment, vote } from '@/routes/repair-bible';
import type { Paginated } from '@/types';

type Reaction = 'like' | 'dislike';
type DiscussionComment = {
    id: number;
    parent_id: number | null;
    body: string;
    author: string;
    created_at: string;
};
export type DiscussionProps = {
    votes: Record<Reaction, number> & { mine: Reaction | null };
    comments: Paginated<DiscussionComment>;
    replies: DiscussionComment[];
    commentCount: number;
};

function CommentForm({
    attemptId,
    parent,
    onClose,
}: {
    attemptId: number;
    parent?: DiscussionComment;
    onClose?: () => void;
}) {
    return (
        <Form
            {...comment.form(attemptId)}
            resetOnSuccess
            onSuccess={onClose}
            options={{ preserveScroll: true }}
            className="grid gap-2"
        >
            {({ errors, processing }) => (
                <>
                    {parent && (
                        <input
                            type="hidden"
                            name="parent_id"
                            value={parent.id}
                        />
                    )}
                    <label>
                        {parent
                            ? `Reply to ${parent.author} (#${parent.id})`
                            : 'Add a comment'}
                        <Textarea
                            autoFocus={!!parent}
                            name="body"
                            required
                            maxLength={3000}
                            rows={3}
                        />
                    </label>
                    {(errors.body || errors.parent_id) && (
                        <p role="alert" className="text-destructive">
                            {errors.body || errors.parent_id}
                        </p>
                    )}
                    <div className="flex gap-2">
                        <Button disabled={processing}>
                            {parent ? 'Post reply' : 'Post comment'}
                        </Button>
                        {parent && (
                            <Button
                                type="button"
                                variant="ghost"
                                disabled={processing}
                                onClick={onClose}
                            >
                                Cancel
                            </Button>
                        )}
                    </div>
                </>
            )}
        </Form>
    );
}

export function RepairAttemptDiscussion({
    attemptId,
    votes,
    comments,
    replies,
    commentCount,
}: DiscussionProps & { attemptId: number }) {
    const { auth } = usePage().props;
    const ballot = useForm({});
    const [replyTo, setReplyTo] = useState<number | null>(null);
    const children = new Map<number, DiscussionComment[]>();
    for (const reply of replies) {
        if (reply.parent_id === null) continue;
        const siblings = children.get(reply.parent_id) ?? [];
        siblings.push(reply);
        children.set(reply.parent_id, siblings);
    }
    function renderComment(
        item: DiscussionComment,
        parent?: DiscussionComment,
        depth = 0,
    ): React.ReactNode {
        return (
            <article
                key={item.id}
                id={`comment-${item.id}`}
                className={
                    parent
                        ? 'mt-3 space-y-1 border-l pl-2 sm:pl-3'
                        : 'space-y-1 border-t pt-3'
                }
                style={
                    depth > 4 ? { paddingLeft: 0, borderLeft: 0 } : undefined
                }
            >
                <header className="flex flex-wrap items-baseline gap-2">
                    <strong>{item.author}</strong>
                    <a
                        className="text-muted-foreground text-sm underline"
                        href={`#comment-${item.id}`}
                    >
                        #{item.id}
                    </a>
                    <time className="text-muted-foreground text-sm">
                        {item.created_at}
                    </time>
                </header>
                {parent && (
                    <a
                        className="text-muted-foreground text-sm underline"
                        href={`#comment-${parent.id}`}
                    >
                        Replying to {parent.author} (#{parent.id})
                    </a>
                )}
                <p className="whitespace-pre-wrap">{item.body}</p>
                {auth.user &&
                    (replyTo === item.id ? (
                        <CommentForm
                            attemptId={attemptId}
                            parent={item}
                            onClose={() => setReplyTo(null)}
                        />
                    ) : (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            aria-label={`Reply to ${item.author}, comment ${item.id}`}
                            onClick={() => setReplyTo(item.id)}
                        >
                            Reply
                        </Button>
                    ))}
                {children
                    .get(item.id)
                    ?.map((reply) => renderComment(reply, item, depth + 1))}
            </article>
        );
    }
    function react(reaction: Reaction) {
        ballot.transform(() => ({
            reaction: votes.mine === reaction ? 'none' : reaction,
        }));
        ballot.put(vote.url(attemptId), { preserveScroll: true });
    }
    return (
        <section className="space-y-5 border-t pt-5">
            <div className="flex gap-2">
                {(['like', 'dislike'] as const).map((reaction) => {
                    const Icon = reaction === 'like' ? ThumbsUp : ThumbsDown;
                    const label = reaction === 'like' ? 'Like' : 'Dislike';
                    return (
                        <Button
                            key={reaction}
                            type="button"
                            variant={
                                votes.mine === reaction ? 'default' : 'outline'
                            }
                            aria-pressed={votes.mine === reaction}
                            onClick={() => react(reaction)}
                            disabled={!auth.user || ballot.processing}
                        >
                            <Icon aria-hidden="true" />
                            {label} {votes[reaction]}
                        </Button>
                    );
                })}
            </div>
            <h2 className="text-xl font-semibold">Comments ({commentCount})</h2>
            {auth.user ? (
                <CommentForm attemptId={attemptId} />
            ) : (
                <Link className="underline" href={login()}>
                    Log in to vote or comment
                </Link>
            )}
            {comments.data.map((item) => renderComment(item))}
            {!comments.total && (
                <p className="text-muted-foreground">No comments yet.</p>
            )}
            <Pagination paginator={comments} />
        </section>
    );
}
