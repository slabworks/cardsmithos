<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Requests\UpdatePaymentRequest;
use App\Models\Payment;
use App\Models\Submission;
use App\Models\Team;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    /**
     * @var list<string>
     */
    private const PERIODS = [
        'this_month',
        'last_month',
        'last_30_days',
        'this_year',
        'last_year',
        'all',
        'custom',
    ];

    /**
     * @var list<string>
     */
    private const SORTS = [
        'paid_at',
        'amount',
        'method',
        'customer',
    ];

    public function index(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', Payment::class);

        $filters = $this->filters($request);
        $query = $this->filteredPayments($current_team, $filters);
        $count = (int) (clone $query)->count('payments.id');

        $payments = (clone $query)
            ->select('payments.*')
            ->with(['submission.customer'])
            ->tap(fn (Builder $builder) => $this->applySort($builder, $filters['sort'], $filters['direction']))
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Payment $payment) => $this->paymentPayload($payment));

        return Inertia::render('payments/index', [
            'payments' => $payments,
            'summary' => [
                'total' => $this->money((clone $query)->sum('payments.amount')),
                'count' => $count,
                'byMethod' => $this->totalsByMethod(clone $query),
            ],
            'series' => $this->series(clone $query, $filters['from'], $filters['to']),
            'hasAny' => $count > 0 || $this->teamHasPayments($current_team),
            'filters' => [
                'period' => $filters['period'],
                'from' => $filters['from']?->toDateString(),
                'to' => $filters['to']?->toDateString(),
                'method' => $filters['method']?->value,
                'search' => $filters['search'],
                'sort' => $filters['sort'],
                'direction' => $filters['direction'],
            ],
            'periods' => $this->periodOptions(),
            'methods' => PaymentMethod::options(),
            'currency' => $current_team->businessSettings?->currency->value ?? 'USD',
        ]);
    }

    public function store(StorePaymentRequest $request, Team $current_team, Submission $submission): RedirectResponse
    {
        Gate::authorize('update', $submission);

        $submission->payments()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment recorded.')]);

        return back();
    }

    public function update(UpdatePaymentRequest $request, Team $current_team, Submission $submission, Payment $payment): RedirectResponse
    {
        Gate::authorize('update', $payment);

        $payment->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment updated.')]);

        return back();
    }

    public function destroy(Team $current_team, Submission $submission, Payment $payment): RedirectResponse
    {
        Gate::authorize('delete', $payment);

        $payment->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment removed.')]);

        return back();
    }

    /**
     * @return array{
     *     period: string,
     *     from: CarbonInterface|null,
     *     to: CarbonInterface|null,
     *     method: PaymentMethod|null,
     *     search: string,
     *     sort: string,
     *     direction: string,
     * }
     */
    private function filters(Request $request): array
    {
        $period = $request->query('period');
        $period = is_string($period) && in_array($period, self::PERIODS, true) ? $period : 'this_month';

        $sort = $request->query('sort');
        $sort = is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'paid_at';

        $today = now()->startOfDay();

        [$from, $to] = match ($period) {
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay(),
            ],
            'last_30_days' => [
                $today->copy()->subDays(29),
                $today->copy(),
            ],
            'this_year' => [
                $today->copy()->startOfYear(),
                $today->copy(),
            ],
            'last_year' => [
                $today->copy()->subYear()->startOfYear(),
                $today->copy()->subYear()->endOfYear()->startOfDay(),
            ],
            'all' => [null, null],
            'custom' => $this->customRange($request, $today),
            default => [
                $today->copy()->startOfMonth(),
                $today->copy(),
            ],
        };

        return [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'method' => PaymentMethod::tryFrom((string) $request->query('method', '')),
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
            'sort' => $sort,
            'direction' => $request->query('direction') === 'asc' ? 'asc' : 'desc',
        ];
    }

    /**
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    private function customRange(Request $request, CarbonInterface $today): array
    {
        $from = $this->parseDate($request->query('from')) ?? $today->copy()->startOfMonth();
        $to = $this->parseDate($request->query('to')) ?? $today->copy();

        if ($from->greaterThan($to)) {
            return [$to, $from];
        }

        return [$from, $to];
    }

    private function parseDate(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = date_create_from_format('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return Carbon::instance($date)->startOfDay();
    }

    /**
     * @param  array{
     *     period: string,
     *     from: CarbonInterface|null,
     *     to: CarbonInterface|null,
     *     method: PaymentMethod|null,
     *     search: string,
     *     sort: string,
     *     direction: string,
     * }  $filters
     * @return Builder<Payment>
     */
    private function filteredPayments(Team $team, array $filters): Builder
    {
        $search = $filters['search'];

        return Payment::query()
            ->join('submissions', 'submissions.id', '=', 'payments.submission_id')
            ->join('customers', 'customers.id', '=', 'submissions.customer_id')
            ->where('submissions.team_id', $team->id)
            ->when($filters['from'] && $filters['to'], fn (Builder $query) => $query->whereBetween('payments.paid_at', [
                $filters['from']->toDateString(),
                $filters['to']->toDateString(),
            ]))
            ->when($filters['method'], fn (Builder $query) => $query->where('payments.method', $filters['method']))
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $inner) use ($search) {
                    $inner->where('payments.reference', 'like', "%{$search}%")
                        ->orWhere('customers.name', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $inner->orWhere('submissions.id', (int) $search);
                    }
                });
            });
    }

    /**
     * @param  Builder<Payment>  $query
     */
    private function applySort(Builder $query, string $sort, string $direction): void
    {
        $column = match ($sort) {
            'amount' => 'payments.amount',
            'method' => 'payments.method',
            'customer' => 'customers.name',
            default => 'payments.paid_at',
        };

        $query->orderBy($column, $direction)->orderBy('payments.id', $direction);
    }

    /**
     * @param  Builder<Payment>  $query
     * @return list<array{method: string, label: string, color: string, total: string, count: int}>
     */
    private function totalsByMethod(Builder $query): array
    {
        return $query
            ->toBase()
            ->selectRaw('payments.method as method, SUM(payments.amount) as total, COUNT(payments.id) as payment_count')
            ->groupBy('payments.method')
            ->orderByRaw('SUM(payments.amount) DESC')
            ->get()
            ->map(function (object $row): array {
                $method = PaymentMethod::from($row->method);

                return [
                    'method' => $method->value,
                    'label' => $method->label(),
                    'color' => $method->color(),
                    'total' => $this->money($row->total),
                    'count' => (int) $row->payment_count,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Payments over the selected range, with empty days or months filled in.
     *
     * @param  Builder<Payment>  $query
     * @return array{granularity: string, points: list<array{key: string, label: string, total: string, count: int}>}
     */
    private function series(Builder $query, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        if ($from === null || $to === null) {
            $bounds = (clone $query)
                ->toBase()
                ->selectRaw('MIN(payments.paid_at) as start_date, MAX(payments.paid_at) as end_date')
                ->first();

            if ($bounds === null || $bounds->start_date === null) {
                return ['granularity' => 'month', 'points' => []];
            }

            $from = Carbon::parse($bounds->start_date)->startOfDay();
            $to = Carbon::parse($bounds->end_date)->startOfDay();
        } else {
            $from = $from->copy()->startOfDay();
            $to = $to->copy()->startOfDay();
        }

        $daily = $from->diffInDays($to, true) <= 62;
        $expression = $this->periodSql($daily);

        $grouped = (clone $query)
            ->toBase()
            ->selectRaw($expression.' as period, SUM(payments.amount) as total, COUNT(payments.id) as payment_count')
            ->groupByRaw($expression)
            ->get()
            ->keyBy(fn (object $row): string => (string) $row->period);

        $points = [];

        if ($daily) {
            $cursor = $from->copy();
            $spansMonths = $from->format('Y-m') !== $to->format('Y-m');

            while ($cursor->lte($to)) {
                $key = $cursor->toDateString();
                $row = $grouped->get($key);

                $points[] = [
                    'key' => $key,
                    'label' => $spansMonths ? $cursor->format('M j') : $cursor->format('j'),
                    'total' => $this->money($row?->total ?? 0),
                    'count' => (int) ($row?->payment_count ?? 0),
                ];

                $cursor = $cursor->addDay();
            }

            return ['granularity' => 'day', 'points' => $points];
        }

        $cursor = $from->copy()->startOfMonth();
        $end = $to->copy()->startOfMonth();
        $spansYears = $from->year !== $to->year;

        while ($cursor->lte($end)) {
            $key = $cursor->format('Y-m');
            $row = $grouped->get($key);

            $points[] = [
                'key' => $key,
                'label' => $spansYears ? $cursor->format('M Y') : $cursor->format('M'),
                'total' => $this->money($row?->total ?? 0),
                'count' => (int) ($row?->payment_count ?? 0),
            ];

            $cursor = $cursor->addMonth();
        }

        return ['granularity' => 'month', 'points' => $points];
    }

    /**
     * Day or month bucket expression for the current database.
     */
    private function periodSql(bool $daily): string
    {
        $driver = DB::connection()->getDriverName();

        if ($daily) {
            return match ($driver) {
                'sqlite' => "strftime('%Y-%m-%d', payments.paid_at)",
                'pgsql' => "to_char(payments.paid_at, 'YYYY-MM-DD')",
                default => "DATE_FORMAT(payments.paid_at, '%Y-%m-%d')",
            };
        }

        return match ($driver) {
            'sqlite' => "strftime('%Y-%m', payments.paid_at)",
            'pgsql' => "to_char(payments.paid_at, 'YYYY-MM')",
            default => "DATE_FORMAT(payments.paid_at, '%Y-%m')",
        };
    }

    private function teamHasPayments(Team $team): bool
    {
        return Payment::query()
            ->whereIn('submission_id', $team->submissions()->select('id'))
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentPayload(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'amount' => $payment->amount,
            'paid_at' => $payment->paid_at->toDateString(),
            'method' => $payment->method->value,
            'methodLabel' => $payment->method->label(),
            'methodColor' => $payment->method->color(),
            'reference' => $payment->reference,
            'customerName' => $payment->submission->customer->name,
            'submissionId' => $payment->submission_id,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function periodOptions(): array
    {
        return [
            ['value' => 'this_month', 'label' => 'This month'],
            ['value' => 'last_month', 'label' => 'Last month'],
            ['value' => 'last_30_days', 'label' => 'Last 30 days'],
            ['value' => 'this_year', 'label' => 'This year'],
            ['value' => 'last_year', 'label' => 'Last year'],
            ['value' => 'all', 'label' => 'All time'],
            ['value' => 'custom', 'label' => 'Custom range'],
        ];
    }

    private function money(mixed $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
