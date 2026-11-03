<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Models\Card;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Shipment;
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
                ->where('expires_at', '>=', now())
                ->count(),
            'revenueThisMonth' => $this->netRevenueBetween($current_team, $monthStart, $monthEnd),
            'expensesThisMonth' => number_format((float) Expense::query()
                ->where('team_id', $current_team->id)
                ->whereBetween('occurred_at', [$monthStart, $monthEnd])
                ->sum('amount'), 2, '.', ''),
        ];

        $today = now()->day;
        $daysInMonth = now()->daysInMonth;
        $sampleDays = collect([1, 5, 10, 15, 20, 25, $today])
            ->filter(fn (int $day) => $day <= $today)
            ->push($today)
            ->unique()
            ->sort()
            ->values();

        $revenuePoints = $sampleDays->map(fn (int $day) => [
            'day' => $day,
            'total' => $day === $today
                ? $stats['revenueThisMonth']
                : $this->netRevenueBetween($current_team, $monthStart, now()->startOfMonth()->addDays($day - 1)->toDateString()),
        ]);

        $projectedRevenue = number_format(
            (float) $stats['revenueThisMonth'] / $today * $daysInMonth,
            2,
            '.',
            '',
        );

        $recentSubmissions = $current_team->submissions()
            ->with(['customer.currentWaiver'])
            ->withCount('cards')
            ->latest()
            ->limit(8)
            ->get()
            ->map(fn (Submission $submission) => $this->submissionSummary($submission));

        return Inertia::render('dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'stats' => $stats,
            'revenueProjection' => [
                'points' => $revenuePoints,
                'today' => $today,
                'daysInMonth' => $daysInMonth,
                'projectedTotal' => $projectedRevenue,
            ],
            'recentSubmissions' => $recentSubmissions,
            'currency' => $current_team->businessSettings?->currency->value ?? 'USD',
        ]);
    }

    /**
     * Payments collected in the range, minus the shipping those payments cover.
     *
     * Shipping is the shipment total on each submission. It is removed in proportion
     * to that submission's bill (fees, shipping, and tax), and never for more than
     * the shipping actually charged. One-off payments have no shipping to remove.
     */
    private function netRevenueBetween(Team $team, string $from, string $to): string
    {
        $paidInRange = $team->payments()
            ->whereDate('paid_at', '>=', $from)
            ->whereDate('paid_at', '<=', $to)
            ->toBase()
            ->selectRaw('submission_id, SUM(amount) as paid')
            ->groupBy('submission_id')
            ->get();

        $revenue = (float) $paidInRange->whereNull('submission_id')->sum('paid');
        $submissionPayments = $paidInRange->whereNotNull('submission_id');

        if ($submissionPayments->isEmpty()) {
            return number_format($revenue, 2, '.', '');
        }

        $submissionIds = $submissionPayments->pluck('submission_id');

        $shippingBySubmission = Shipment::query()
            ->whereIn('submission_id', $submissionIds)
            ->toBase()
            ->selectRaw('submission_id, SUM(amount) as total')
            ->groupBy('submission_id')
            ->pluck('total', 'submission_id');

        $feesBySubmission = Card::query()
            ->whereIn('submission_id', $submissionIds)
            ->toBase()
            ->selectRaw('submission_id, SUM(estimated_fee) as total')
            ->groupBy('submission_id')
            ->pluck('total', 'submission_id');

        $paidBySubmission = Payment::query()
            ->whereIn('submission_id', $submissionIds)
            ->toBase()
            ->selectRaw('submission_id, SUM(amount) as total')
            ->groupBy('submission_id')
            ->pluck('total', 'submission_id');

        $taxRate = (float) ($team->businessSettings->tax_rate ?? 0);

        foreach ($submissionPayments as $payment) {
            $fees = (float) ($feesBySubmission[$payment->submission_id] ?? 0);
            $shipping = (float) ($shippingBySubmission[$payment->submission_id] ?? 0);
            $tax = round(($fees + $shipping) * $taxRate / 100, 2);
            $bill = round($fees + $shipping + $tax, 2);

            $revenue += $this->revenueNetOfShipping(
                (float) $payment->paid,
                (float) ($paidBySubmission[$payment->submission_id] ?? 0),
                $shipping,
                $bill,
            );
        }

        return number_format($revenue, 2, '.', '');
    }

    /**
     * Portion of a submission's payments that is not shipping.
     */
    private function revenueNetOfShipping(float $paidInRange, float $paidInTotal, float $shipping, float $bill): float
    {
        if ($paidInRange <= 0 || $shipping <= 0 || $bill <= 0 || $paidInTotal <= 0) {
            return $paidInRange;
        }

        $shippingInCollections = min($shipping, round($paidInTotal * ($shipping / $bill), 2));
        $shippingInRange = round($shippingInCollections * ($paidInRange / $paidInTotal), 2);

        return round($paidInRange - $shippingInRange, 2);
    }
}
