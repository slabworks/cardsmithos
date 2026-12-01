<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\ExpenseCategory;
use App\Enums\SubmissionStatus;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Models\Card;
use App\Models\Shipment;
use App\Models\Submission;
use App\Models\Team;
use App\Models\TeamInvitation;
use Carbon\CarbonImmutable;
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

        $now = now()->toImmutable();
        $month = $now->startOfMonth();
        $monthStart = $month->toDateString();
        $monthEnd = $now->endOfMonth()->toDateString();
        $today = $now->day;
        $daysInMonth = $now->daysInMonth;
        $revenue = $this->monthlyRevenue($current_team, $month, $today);

        $submissionIds = $current_team->submissions()->select('id');

        $expenses = $current_team->expenses()->toBase()
            ->whereBetween('occurred_at', [$monthStart, $monthEnd])
            ->selectRaw('SUM(amount) AS total, SUM(CASE WHEN category <> ? THEN amount ELSE 0 END) AS non_shipping', [ExpenseCategory::Shipping->value])
            ->firstOrFail();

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
            'revenueThisMonth' => $revenue['byDay'][$today],
            'expensesThisMonth' => number_format((float) $expenses->total, 2, '.', ''),
        ];

        $revenuePoints = array_map(fn (int $day) => [
            'day' => $day,
            'total' => $revenue['byDay'][$day],
        ], array_keys($revenue['byDay']));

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
            'submissionProfit' => $this->submissionProfit(
                $current_team,
                $revenue['bySubmission'],
                (int) round((float) $expenses->non_shipping * 100),
            ),
            'currency' => $current_team->businessSettings?->currency->value ?? 'USD',
        ]);
    }

    /**
     * @param  array<int, int>  $revenueInCents
     * @return array{month: string, count: int, average: ?string, total: string, expenses: string, submissions: list<array{id: int, customerName: string, revenue: string, expenses: string, profit: string}>}
     */
    private function submissionProfit(Team $team, array $revenueInCents, int $expenses): array
    {
        $count = count($revenueInCents);
        $share = $count > 0 ? intdiv($expenses, $count) : 0;
        $remainder = $count > 0 ? $expenses % $count : 0;
        $total = $count > 0 ? array_sum($revenueInCents) - $expenses : 0;

        $recent = array_slice($revenueInCents, 0, 8, true);
        $submissions = $recent === [] ? collect() : $team->submissions()
            ->join('customers', 'customers.id', '=', 'submissions.customer_id')
            ->whereIntegerInRaw('submissions.id', array_keys($recent))
            ->toBase()
            ->orderByDesc('submissions.id')
            ->get(['submissions.id', 'customers.name']);

        $rows = [];
        foreach ($submissions as $index => $submission) {
            $revenue = $recent[$submission->id];
            $allocatedExpenses = $share + ($index < $remainder ? 1 : 0);
            $profit = $revenue - $allocatedExpenses;
            $rows[] = [
                'id' => $submission->id,
                'customerName' => $submission->name,
                'revenue' => number_format($revenue / 100, 2, '.', ''),
                'expenses' => number_format($allocatedExpenses / 100, 2, '.', ''),
                'profit' => number_format($profit / 100, 2, '.', ''),
            ];
        }

        return [
            'month' => now()->format('F Y'),
            'count' => $count,
            'average' => $count > 0 ? number_format($total / $count / 100, 2, '.', '') : null,
            'total' => number_format($total / 100, 2, '.', ''),
            'expenses' => number_format($expenses / 100, 2, '.', ''),
            'submissions' => $rows,
        ];
    }

    /**
     * Cumulative net revenue at each chart point. The final point uses the full
     * month's collections to match the month-to-date dashboard statistic.
     *
     * @return array{byDay: array<int, string>, bySubmission: array<int, int>}
     */
    private function monthlyRevenue(Team $team, CarbonImmutable $month, int $today): array
    {
        $nextMonth = $month->addMonth()->toDateString();
        $payments = $team->payments()->toBase()
            ->where(fn ($query) => $query->whereNull('submission_id')
                ->orWhereIn('submission_id', $team->submissions()->select('id')))
            ->where('paid_at', '>=', $month->toDateString())
            ->where('paid_at', '<', $nextMonth)
            ->select('submission_id')
            ->groupBy('submission_id')
            ->orderByDesc('submission_id');

        $columns = [];
        foreach ([1, 5, 10, 15, 20, 25] as $day) {
            if ($day >= $today) {
                break;
            }

            $columns[$day] = "paid_{$day}";
            $payments->selectRaw("SUM(CASE WHEN paid_at < ? THEN amount ELSE 0 END) AS paid_{$day}", [$month->addDays($day)->toDateString()]);
        }
        $columns[$today] = 'paid_month';
        $payments->selectRaw('SUM(amount) AS paid_month');

        $paidByDay = $payments->get();
        $oneOff = $paidByDay->firstWhere('submission_id', null);
        $revenue = [];
        foreach ($columns as $day => $column) {
            $revenue[$day] = (float) ($oneOff->{$column} ?? 0);
        }

        $submissionPayments = $paidByDay->whereNotNull('submission_id');
        if ($submissionPayments->isEmpty()) {
            return [
                'byDay' => array_map(fn (float $amount) => number_format($amount, 2, '.', ''), $revenue),
                'bySubmission' => [],
            ];
        }

        $submissionIds = $submissionPayments->pluck('submission_id');

        $shippingBySubmission = Shipment::query()
            ->whereIntegerInRaw('submission_id', $submissionIds)
            ->toBase()
            ->selectRaw('submission_id, SUM(amount) as total')
            ->groupBy('submission_id')
            ->pluck('total', 'submission_id');

        $feesBySubmission = Card::query()
            ->whereIntegerInRaw('submission_id', $submissionIds)
            ->toBase()
            ->selectRaw('submission_id, SUM(estimated_fee) as total')
            ->groupBy('submission_id')
            ->pluck('total', 'submission_id');

        $paidBySubmission = $team->payments()
            ->whereIntegerInRaw('submission_id', $submissionIds)
            ->toBase()
            ->selectRaw('submission_id, SUM(amount) as total')
            ->groupBy('submission_id')
            ->pluck('total', 'submission_id');

        $taxRate = (float) ($team->businessSettings->tax_rate ?? 0);

        $revenueInCents = [];
        foreach ($submissionPayments as $payment) {
            $fees = (float) ($feesBySubmission[$payment->submission_id] ?? 0);
            $shipping = (float) ($shippingBySubmission[$payment->submission_id] ?? 0);
            $tax = round($fees * $taxRate / 100, 2);
            $bill = round($fees + $shipping + $tax, 2);

            foreach ($columns as $day => $column) {
                $net = $this->revenueNetOfShipping(
                    (float) $payment->{$column},
                    (float) ($paidBySubmission[$payment->submission_id] ?? 0),
                    $shipping,
                    $bill,
                );
                $revenue[$day] += $net;

                if ($day === $today) {
                    $revenueInCents[$payment->submission_id] = (int) round($net * 100);
                }
            }
        }

        return [
            'byDay' => array_map(fn (float $amount) => number_format($amount, 2, '.', ''), $revenue),
            'bySubmission' => $revenueInCents,
        ];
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
