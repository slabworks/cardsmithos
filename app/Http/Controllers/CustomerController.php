<?php

namespace App\Http\Controllers;

use App\Enums\CustomerPlatform;
use App\Enums\ReferralSource;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\Submission;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', Customer::class);

        $search = trim((string) $request->query('search', ''));

        $customers = fn () => $current_team->customers()
            ->withCount('submissions')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('handle', 'like', "%{$search}%")))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Customer $customer) => [
                'id' => $customer->team_number,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'platform' => $customer->platform?->value,
                'platformLabel' => $customer->platform?->label(),
                'handle' => $customer->handle,
                'submissionsCount' => $customer->submissions_count,
                'createdAt' => $customer->created_at?->toISOString(),
            ]);

        return Inertia::render('customers/index', [
            'customers' => $customers,
            'printCustomers' => Inertia::optional(fn () => $current_team->customers()->orderBy('name')->toBase()->get(['team_number as id', 'name'])),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('customers/create', [
            ...$this->formOptions(),
            'forSubmission' => $request->query('next') === 'submission',
        ]);
    }

    public function store(StoreCustomerRequest $request, Team $current_team): RedirectResponse
    {
        Gate::authorize('create', Customer::class);

        $customer = $current_team->customers()->create([
            ...$request->validated(),
            'user_id' => $this->authenticatedUser($request)->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer created.')]);

        if ($request->input('next') === 'submission') {
            return to_route('submissions.create', ['current_team' => $current_team->slug, 'customer' => $customer->team_number]);
        }

        return to_route('customers.show', ['current_team' => $current_team->slug, 'customer' => $customer]);
    }

    public function show(Team $current_team, Customer $customer): Response
    {
        Gate::authorize('view', $customer);

        $customer->load([
            'currentWaiver',
            'serviceWaivers' => fn ($query) => $query->latest()->limit(20),
        ]);

        $submissions = $customer->submissions()
            ->withCount('cards')
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Submission $submission) => [
                'id' => $submission->team_number,
                'status' => $submission->status->value,
                'statusLabel' => $submission->status->label(),
                'statusColor' => $submission->status->color(),
                'cardsCount' => $submission->cards_count,
                'createdAt' => $submission->created_at?->toISOString(),
            ]);

        return Inertia::render('customers/show', [
            'customer' => $this->customerPayload($customer),
            'waivers' => $customer->serviceWaivers->map(fn ($waiver) => [
                'id' => $waiver->team_number,
                'status' => $waiver->status(),
                'statusLabel' => $waiver->statusLabel(),
                'statusColor' => $waiver->statusColor(),
                'isSigned' => $waiver->isSigned(),
                'signedAt' => $waiver->signed_at?->toISOString(),
                'signerName' => $waiver->signer_name,
                'expiresAt' => $waiver->expires_at->toISOString(),
                'createdAt' => $waiver->created_at?->toISOString(),
            ])->values(),
            'submissions' => $submissions,
        ]);
    }

    public function edit(Team $current_team, Customer $customer): Response
    {
        Gate::authorize('update', $customer);

        return Inertia::render('customers/edit', [
            'customer' => $this->customerPayload($customer),
            ...$this->formOptions(),
        ]);
    }

    public function update(UpdateCustomerRequest $request, Team $current_team, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);

        $customer->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer updated.')]);

        return to_route('customers.show', ['current_team' => $current_team->slug, 'customer' => $customer]);
    }

    public function destroy(Team $current_team, Customer $customer): RedirectResponse
    {
        Gate::authorize('delete', $customer);

        DB::transaction(function () use ($current_team, $customer): void {
            $customer = $current_team->customers()->lockForUpdate()->findOrFail($customer->id);
            $submissions = Submission::query()->whereBelongsTo($customer);
            (clone $submissions)->orderBy('id')->lockForUpdate()->pluck('id');
            abort_if($submissions->withForeignOwnership($current_team)->exists(), 409);

            $customer->delete();
        }, attempts: 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer deleted.')]);

        return to_route('customers.index', ['current_team' => $current_team->slug]);
    }

    /**
     * @return array<string, mixed>
     */
    private function customerPayload(Customer $customer): array
    {
        return [
            'id' => $customer->team_number,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'platform' => $customer->platform?->value,
            'platformLabel' => $customer->platform?->label(),
            'handle' => $customer->handle,
            'referral_source' => $customer->referral_source?->value,
            'referralSourceLabel' => $customer->referral_source?->label(),
            'address_line' => $customer->address_line,
            'address_city' => $customer->address_city,
            'address_region' => $customer->address_region,
            'address_postal_code' => $customer->address_postal_code,
            'address_country' => $customer->address_country,
            'notes' => $customer->notes,
            'hasSignedWaiver' => $customer->hasSignedWaiver(),
            'createdAt' => $customer->created_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'platforms' => CustomerPlatform::options(),
            'referralSources' => ReferralSource::options(),
        ];
    }
}
