<?php

namespace App\Http\Controllers;

use App\Actions\Waivers\AssignServiceWaiver;
use App\Actions\Waivers\CreateCustomerFromWaiver;
use App\Actions\Waivers\EmailShippingInstructions;
use App\Actions\Waivers\IssueServiceWaiver;
use App\Actions\Waivers\RenewServiceWaiver;
use App\Http\Controllers\Concerns\PresentsShopResources;
use App\Http\Requests\AssignServiceWaiverRequest;
use App\Http\Requests\StoreServiceWaiverRequest;
use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\ServiceWaiver;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

class ServiceWaiverController extends Controller
{
    use PresentsShopResources;

    public function index(Request $request, Team $current_team): Response
    {
        Gate::authorize('viewAny', ServiceWaiver::class);

        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));
        $packageCode = ServiceWaiver::normalizePackageCode($search);

        $waivers = $current_team->serviceWaivers()
            ->with(['customer' => fn ($query) => $query->whereBelongsTo($current_team)])
            ->when($search !== '', function ($query) use ($search, $packageCode, $current_team) {
                $query->where(function ($query) use ($search, $packageCode, $current_team) {
                    $query->where('signer_name', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', fn ($query) => $query->whereBelongsTo($current_team)->where('name', 'like', '%'.$search.'%'));

                    if (preg_match('/^#?(\d+)$/D', $search, $number)) {
                        $query->orWhere('team_number', (int) $number[1]);
                    }

                    if ($packageCode !== '') {
                        $query->orWhere('package_code', 'like', '%'.$packageCode.'%');
                    }
                });
            })
            ->when($status === 'unsigned', fn ($query) => $query
                ->whereNull('signed_at')
                ->where('expires_at', '>=', now()))
            ->when($status === 'signed', fn ($query) => $query->whereNotNull('signed_at'))
            ->when($status === 'expired', fn ($query) => $query
                ->whereNull('signed_at')
                ->where('expires_at', '<', now()))
            ->when($status === 'unassigned', fn ($query) => $query->whereNull('customer_id'))
            ->latest()
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (ServiceWaiver $waiver) => $this->waiverPayload($waiver));

        return Inertia::render('waivers/index', [
            'waivers' => $waivers,
            'filters' => [
                'status' => $status !== '' ? $status : null,
                'search' => $search !== '' ? $search : null,
            ],
            'statuses' => [
                ['value' => 'unsigned', 'label' => 'Unsigned'],
                ['value' => 'signed', 'label' => 'Signed'],
                ['value' => 'expired', 'label' => 'Expired'],
                ['value' => 'unassigned', 'label' => 'Unassigned'],
            ],
        ]);
    }

    public function create(Request $request, Team $current_team): Response
    {
        Gate::authorize('create', ServiceWaiver::class);

        return Inertia::render('waivers/create', [
            'customers' => $this->customerOptions($current_team),
            'selectedCustomerId' => $request->integer('customer') ?: null,
        ]);
    }

    public function store(StoreServiceWaiverRequest $request, Team $current_team, IssueServiceWaiver $issueServiceWaiver): RedirectResponse
    {
        Gate::authorize('create', ServiceWaiver::class);

        $customerId = $request->integer('customer_id');
        $customer = $customerId
            ? $current_team->customers()->findOrFail($customerId)
            : null;

        $waiver = $issueServiceWaiver->handle($current_team, $customer);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Waiver link created.')]);

        return to_route('waivers.show', ['current_team' => $current_team->slug, 'serviceWaiver' => $waiver]);
    }

    public function show(Request $request, Team $current_team, ServiceWaiver $serviceWaiver): Response
    {
        Gate::authorize('view', $serviceWaiver);

        $serviceWaiver->load(['customer' => fn ($query) => $query->whereBelongsTo($current_team)]);
        $inquiries = Inquiry::enabled() ? $current_team->inquiries()->where('service_waiver_id', $serviceWaiver->id)
            ->latest('id')->get(['team_number as id', 'name', 'confirmed_at']) : collect();
        $contact = ! Inquiry::enabled() && $serviceWaiver->customer_id === null ? $serviceWaiver->pendingInquiryEmail() : null;
        $customers = $serviceWaiver->customer_id === null && $inquiries->whereNull('confirmed_at')->isEmpty()
            ? $this->customerOptions($current_team, $contact) : [];

        return Inertia::render('waivers/show', [
            'waiver' => $this->waiverPayload($serviceWaiver),
            'returnSubmissionId' => $serviceWaiver->customer_id !== null && $request->filled('submission')
                ? $current_team->submissions()->where('customer_id', $serviceWaiver->customer_id)
                    ->where('team_number', $request->integer('submission'))->value('team_number')
                : null,
            'inquiries' => $inquiries,
            'estimates' => $current_team->estimates()->where('service_waiver_id', $serviceWaiver->id)
                ->latest('id')->get(['team_number as id', 'status']),
            'cards' => $serviceWaiver->card_roster ?? [],
            'customers' => $customers,
            'hasMatchingCustomer' => $contact !== null && $customers !== [],
            'canEmailShippingInstructions' => $this->canEmailShippingInstructions($current_team, $serviceWaiver),
        ]);
    }

    /**
     * Email the signer the shop's mailing address and how to ship their cards.
     */
    public function shippingInstructions(Team $current_team, ServiceWaiver $serviceWaiver, EmailShippingInstructions $emailShippingInstructions): RedirectResponse
    {
        Gate::authorize('update', $serviceWaiver);

        if (! $serviceWaiver->isSigned() || blank($serviceWaiver->signer_email)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This waiver has not been signed yet.')]);

            return back();
        }

        if (blank($current_team->businessSettings?->mailing_address)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Add a mailing address in shop settings before emailing shipping instructions.')]);

            return back();
        }

        $emailShippingInstructions->handle($serviceWaiver);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Shipping instructions and a printable package slip sent to :email.', ['email' => $serviceWaiver->signer_email])]);

        return back();
    }

    public function update(AssignServiceWaiverRequest $request, Team $current_team, ServiceWaiver $serviceWaiver, AssignServiceWaiver $assignServiceWaiver): RedirectResponse
    {
        Gate::authorize('update', $serviceWaiver);

        $customer = $current_team->customers()->findOrFail($request->integer('customer_id'));

        $assignServiceWaiver->handle($serviceWaiver, $customer);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Waiver assigned to :name.', ['name' => $customer->name])]);

        return back();
    }

    /**
     * Create a customer from the signature on an unassigned waiver and assign it.
     */
    public function createCustomer(Request $request, Team $current_team, ServiceWaiver $serviceWaiver, CreateCustomerFromWaiver $createCustomerFromWaiver): RedirectResponse
    {
        Gate::authorize('update', $serviceWaiver);
        Gate::authorize('create', Customer::class);

        if (Inquiry::enabled() && $serviceWaiver->inquiries()->whereBelongsTo($current_team)->whereNull('confirmed_at')->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Confirm the customer on the linked repair inquiry.')]);

            return back();
        }

        $creator = $request->user();

        if (! $creator instanceof User) {
            abort(403);
        }

        try {
            $customer = $createCustomerFromWaiver->handle($serviceWaiver, $creator);
        } catch (LogicException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __($exception->getMessage())]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Customer :name created from this waiver.', ['name' => $customer->name])]);

        return back();
    }

    public function renew(Team $current_team, ServiceWaiver $serviceWaiver, RenewServiceWaiver $renewServiceWaiver): RedirectResponse
    {
        Gate::authorize('update', $serviceWaiver);

        if ($serviceWaiver->isSigned()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This waiver has already been signed.')]);

            return back();
        }

        $renewServiceWaiver->handle($serviceWaiver);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Waiver link renewed.')]);

        return back();
    }

    public function destroy(Team $current_team, ServiceWaiver $serviceWaiver): RedirectResponse
    {
        Gate::authorize('delete', $serviceWaiver);

        $serviceWaiver->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Waiver deleted.')]);

        return to_route('waivers.index', ['current_team' => $current_team->slug]);
    }

    private function canEmailShippingInstructions(Team $team, ServiceWaiver $waiver): bool
    {
        return $waiver->isSigned()
            && filled($waiver->signer_email)
            && filled($team->businessSettings?->mailing_address);
    }

    /**
     * @return list<array{id: int, name: string, hasSignedWaiver: bool}>
     */
    private function customerOptions(Team $team, ?string $email = null): array
    {
        return array_values($team->customers()
            ->when($email, fn ($query, string $email) => $query->matchingEmail($email))
            ->with('currentWaiver')
            ->orderBy('name')
            ->get()
            ->map(fn (Customer $customer) => [
                'id' => $customer->team_number,
                'name' => $customer->name,
                'hasSignedWaiver' => $customer->hasSignedWaiver(),
            ])
            ->all());
    }
}
