<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Models\Card;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamInvitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use PresentsShopResources;

    public function __invoke(Request $request, Team $current_team): Response
    {
        $email = strtolower($request->user()->email);

        $pendingInvitations = TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now()))
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => [
                    'name' => $invitation->team->name,
                    'slug' => $invitation->team->slug,
                ],
            ]);

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $submissionIds = $current_team->submissions()->select('id');

        $stats = [
            'customers' => $current_team->customers()->count(),
            'openSubmissions' => $current_team->submissions()
                ->whereIn('status', [SubmissionStatus::Pending, SubmissionStatus::InProgress])
                ->count(),
            'cardsInProgress' => Card::query()
                ->whereIn('submission_id', $submissionIds)
                ->where('status', CardStatus::InProgress)
                ->count(),
            'unsignedWaivers' => $current_team->serviceWaivers()
                ->whereNull('signed_at')
                ->whereHas('submission', fn ($query) => $query->where('status', SubmissionStatus::Pending))
                ->count(),
            'revenueThisMonth' => number_format((float) Payment::query()
                ->whereIn('submission_id', $submissionIds)
                ->whereBetween('paid_at', [$monthStart, $monthEnd])
                ->sum('amount'), 2, '.', ''),
            'expensesThisMonth' => number_format((float) Expense::query()
                ->where('team_id', $current_team->id)
                ->whereBetween('occurred_at', [$monthStart, $monthEnd])
                ->sum('amount'), 2, '.', ''),
        ];

        $recentSubmissions = $current_team->submissions()
            ->with(['customer', 'waiver'])
            ->withCount('cards')
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Submission $submission) => $this->submissionSummary($submission));

        return Inertia::render('dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'stats' => $stats,
            'recentSubmissions' => $recentSubmissions,
            'currency' => $current_team->businessSettings?->currency->value ?? 'USD',
        ]);
    }
}
