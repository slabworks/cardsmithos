<?php

namespace App\Http\Controllers;

use App\Enums\CardStatus;
use App\Enums\Currency;
use App\Enums\ExpenseCategory;
use App\Enums\SubmissionStatus;
use App\Models\Card;
use App\Models\Shipment;
use App\Models\Team;
use App\Models\TeamInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Team $current_team): Response
    {
        $email = strtolower($this->authenticatedUser($request)->email);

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
            'expensesThisMonth' => number_format($this->aggregateAmount($expenses->total), 2, '.', ''),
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

        return Inertia::render('dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'stats' => $stats,
            'revenueProjection' => [
                'points' => $revenuePoints,
                'today' => $today,
                'daysInMonth' => $daysInMonth,
                'projectedTotal' => $projectedRevenue,
            ],
            'submissionProfit' => $this->submissionProfit(
                $current_team,
                $revenue['bySubmission'],
                (int) round($this->aggregateAmount($expenses->non_shipping) * 100),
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
        $submissions = $recent === [] ? [] : $team->submissions()
            ->join('customers', 'customers.id', '=', 'submissions.customer_id')
            ->whereIntegerInRaw('submissions.id', array_keys($recent))
            ->toBase()
            ->orderByDesc('submissions.id')
            ->get(['submissions.id', 'submissions.team_number', 'customers.name']);

        $rows = [];
        foreach ($submissions as $index => $submission) {
            if (! is_numeric($submission->id) || ! is_numeric($submission->team_number) || ! is_string($submission->name)) {
                continue;
            }
            $submissionId = (int) $submission->id;
            $revenue = $recent[$submissionId];
            $allocatedExpenses = $share + ($index < $remainder ? 1 : 0);
            $profit = $revenue - $allocatedExpenses;
            $rows[] = [
                'id' => (int) $submission->team_number,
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
        $payments = $team->payments()
            ->inCurrency($team, $team->businessSettings->currency ?? Currency::Usd)
            ->toBase()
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
            $revenue[$day] = $this->aggregateAmount($oneOff->{$column} ?? null);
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
            ->whereIntegerInRaw('cards.submission_id', $submissionIds)
            ->join('submissions', 'submissions.id', '=', 'cards.submission_id')
            ->leftJoin('estimates', fn (JoinClause $join) => $join->on('estimates.id', '=', 'submissions.estimate_id')
                ->on('estimates.team_id', '=', 'submissions.team_id'))
            ->toBase()
            ->selectRaw('cards.submission_id, SUM(cards.estimated_fee) as total, MAX(estimates.tax_basis_points) as quoted_tax')
            ->groupBy('cards.submission_id')
            ->get()
            ->keyBy('submission_id');

        $paidBySubmission = $team->payments()
            ->whereIntegerInRaw('submission_id', $submissionIds)
            ->toBase()
            ->selectRaw('submission_id, SUM(amount) as total')
            ->groupBy('submission_id')
            ->pluck('total', 'submission_id');

        $shopTaxRate = (float) ($team->businessSettings->tax_rate ?? 0);

        $revenueInCents = [];
        foreach ($submissionPayments as $payment) {
            if (! is_numeric($payment->submission_id)) {
                continue;
            }

            $submissionId = (int) $payment->submission_id;
            $quotedFees = $feesBySubmission->get($submissionId);
            $fees = $this->aggregateAmount($quotedFees->total ?? null);
            $quotedTax = $quotedFees->quoted_tax ?? null;
            $taxRate = is_numeric($quotedTax) ? (float) $quotedTax / 100 : $shopTaxRate;
            $shipping = $this->aggregateAmount($shippingBySubmission->get($submissionId));
            $paidInTotal = $this->aggregateAmount($paidBySubmission->get($submissionId));
            $tax = round($fees * $taxRate / 100, 2);
            $bill = round($fees + $shipping + $tax, 2);

            foreach ($columns as $day => $column) {
                $net = $this->revenueNetOfShipping(
                    $this->aggregateAmount($payment->{$column}),
                    $paidInTotal,
                    $shipping,
                    $bill,
                );
                $revenue[$day] += $net;

                if ($day === $today) {
                    $revenueInCents[$submissionId] = (int) round($net * 100);
                }
            }
        }

        return [
            'byDay' => array_map(fn (float $amount) => number_format($amount, 2, '.', ''), $revenue),
            'bySubmission' => $revenueInCents,
        ];
    }

    private function aggregateAmount(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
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
