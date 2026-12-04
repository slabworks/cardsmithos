<?php

namespace App\Http\Controllers;

use App\Models\RepairAttempt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RepairAttemptDiscussionController extends Controller
{
    public function vote(Request $request, RepairAttempt $attempt): RedirectResponse
    {
        $request->validate(['reaction' => 'required|in:like,dislike,none']);
        $identity = ['repair_attempt_id' => $attempt->id, 'user_id' => $request->user()?->id ?? abort(401)];
        $reaction = $request->string('reaction')->toString();
        if ($reaction === 'none') {
            DB::table('repair_attempt_votes')->where($identity)->delete();
        } else {
            DB::table('repair_attempt_votes')->upsert([...$identity, 'reaction' => $reaction], array_keys($identity), ['reaction']);
        }

        return back();
    }

    public function comment(Request $request, RepairAttempt $attempt): RedirectResponse
    {
        $request->validate([
            'body' => 'required|string|max:3000',
            'parent_id' => ['nullable', 'integer', Rule::exists('repair_attempt_comments', 'id')->where('repair_attempt_id', $attempt->id)],
        ]);
        $parent = $request->filled('parent_id') ? DB::table('repair_attempt_comments')
            ->where('repair_attempt_id', $attempt->id)->where('id', $request->integer('parent_id'))->firstOrFail() : null;
        $id = DB::table('repair_attempt_comments')->insertGetId([
            'parent_id' => $parent?->id,
            'thread_id' => $parent?->thread_id ?? $parent?->id,
            'repair_attempt_id' => $attempt->id,
            'user_id' => $request->user()?->id ?? abort(401),
            'body' => $request->string('body')->toString(),
        ]);

        if ($parent === null) {
            return to_route('repair-bible.show', $attempt);
        }
        $newerThreads = DB::table('repair_attempt_comments')->where('repair_attempt_id', $attempt->id)
            ->whereNull('parent_id')->where('id', '>', $parent->thread_id ?? $parent->id)->count();

        return redirect()->to(route('repair-bible.show', [$attempt, 'page' => intdiv($newerThreads, 20) + 1]).'#comment-'.$id);
    }
}
