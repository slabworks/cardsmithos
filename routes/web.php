<?php

use App\Http\Controllers\BusinessSettingsController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CardCustomerPhotoController;
use App\Http\Controllers\CardIdentifierController;
use App\Http\Controllers\CardPhotoController;
use App\Http\Controllers\CardPhotoMarkController;
use App\Http\Controllers\CardRepairStepController;
use App\Http\Controllers\CardTreatmentController;
use App\Http\Controllers\CatalogCardController;
use App\Http\Controllers\CustomerCommunicationController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerEstimateController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\EstimateSubmissionController;
use App\Http\Controllers\EstimateWaiverController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\InquiryEstimateController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PackageCodeController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PublicInquiryController;
use App\Http\Controllers\RepairAttemptDiscussionController;
use App\Http\Controllers\RepairBibleController;
use App\Http\Controllers\RepairMeasurementExportController;
use App\Http\Controllers\RepairWeightCalculatorController;
use App\Http\Controllers\ServiceWaiverController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialPreviewController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\SubmissionPortalLinkController;
use App\Http\Controllers\SubmissionWaiverController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\WaiverController;
use App\Http\Middleware\EnsureInquiriesEnabled;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\EnsureTodosEnabled;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::name('home')->group(fn () => Route::inertia('/', 'welcome'));

Route::get('shop-logos/{uuid}', [BusinessSettingsController::class, 'logo'])->whereUuid('uuid')->name('shop-logo');

Route::get('social-preview.png', SocialPreviewController::class)->middleware('signed:relative')->name('social-preview');

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
*/

Route::prefix('repairs')->name('repair-bible.')->controller(RepairBibleController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('calculator', RepairWeightCalculatorController::class)->name('calculator');
    Route::get('measurements.csv', RepairMeasurementExportController::class)->name('measurements');
    Route::get('guides/{slug}', 'guide')->where('slug', '[a-z0-9-]+')->name('guide');
    Route::get('cards/search', 'searchCards')->middleware('throttle:120,1')->name('searchCards');
    Route::get('cards/{card}', 'card')->name('card');
    Route::get('sets/{set}', 'set')->name('set');
    Route::get('attempts/{attempt}', 'show')->name('show');
    Route::put('attempts/{attempt}/vote', [RepairAttemptDiscussionController::class, 'vote'])->middleware(['auth', 'throttle:60,1'])->name('vote');
    Route::post('attempts/{attempt}/comments', [RepairAttemptDiscussionController::class, 'comment'])->middleware(['auth', 'throttle:10,1'])->name('comment');
    Route::post('sets/{set}/attempts', 'storeForSet')->middleware(['auth', 'throttle:10,1'])->name('publish');
    Route::post('cards/{card}/attempts', 'store')->middleware(['auth', 'throttle:10,1'])->name('store');
});

Route::get('directory', [DirectoryController::class, 'index'])->name('directory.index');
Route::get('c/{slug}', [DirectoryController::class, 'show'])->name('directory.show');

Route::prefix('c/{slug}/inquiry')->name('inquiry.')->middleware(EnsureInquiriesEnabled::class)->group(function () {
    Route::get('/', [PublicInquiryController::class, 'create'])->name('create');
    Route::post('/', [PublicInquiryController::class, 'store'])->middleware('throttle:5,1,inquiry-submit:')->name('store');
    Route::post('cards/search', [PublicInquiryController::class, 'searchCards'])->middleware('throttle:60,1,inquiry-search:')->name('search');
    Route::get('received', [PublicInquiryController::class, 'received'])->name('received');
});

Route::middleware('signed:relative')->group(function () {
    Route::get('waiver/{serviceWaiver}', [WaiverController::class, 'show'])->name('waiver.show');
    Route::post('waiver/{serviceWaiver}/cards/search', [WaiverController::class, 'searchCards'])
        ->middleware('throttle:60,1')
        ->name('waiver.cards.search');
    Route::post('waiver/{serviceWaiver}/sign', [WaiverController::class, 'sign'])
        ->middleware('throttle:10,1')
        ->name('waiver.sign');
});

Route::get('portal/{submission:portal_token}', [CustomerPortalController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('portal.show');

Route::get('estimate/{estimate:token}', [CustomerEstimateController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('estimate.show');
Route::post('estimate/{estimate:token}/waiver', [CustomerEstimateController::class, 'waiver'])
    ->middleware([EnsureInquiriesEnabled::class, 'throttle:10,1'])
    ->name('estimate.waiver');
Route::post('estimate/{estimate:token}/response', [CustomerEstimateController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('estimate.respond');

Route::get('packages/{code}/qr', [PackageCodeController::class, 'qr'])
    ->middleware('throttle:60,1')
    ->name('packages.qr');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('packages/{code}', PackageCodeController::class)->name('packages.show');
});

/*
|--------------------------------------------------------------------------
| Shop workspace
|--------------------------------------------------------------------------
*/

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->scopeBindings()
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('shop', [BusinessSettingsController::class, 'edit'])->name('shop.edit');
        Route::patch('shop', [BusinessSettingsController::class, 'update'])->name('shop.update');
        Route::get('shop/waiver', [BusinessSettingsController::class, 'editWaiver'])->name('shop.waiver.edit');
        Route::patch('shop/waiver', [BusinessSettingsController::class, 'updateWaiver'])->name('shop.waiver.update');
        Route::get('shop/mailing-address', [BusinessSettingsController::class, 'editMailingAddress'])
            ->middleware(RequirePassword::class)
            ->name('shop.mailing-address.edit');
        Route::patch('shop/mailing-address', [BusinessSettingsController::class, 'updateMailingAddress'])
            ->middleware(RequirePassword::class)
            ->name('shop.mailing-address.update');

        Route::middleware(EnsureInquiriesEnabled::class)->group(function () {
            Route::resource('inquiries', InquiryController::class)->only(['index', 'show']);
            Route::post('inquiries/{inquiry}/estimates', [InquiryEstimateController::class, 'store'])->name('inquiries.estimates.store');
            Route::post('inquiries/{inquiry}/waiver', [InquiryController::class, 'prepareWaiver'])->name('inquiries.waiver.store');
            Route::post('inquiries/{inquiry}/confirm', [InquiryController::class, 'confirm'])->name('inquiries.confirm');
        });

        Route::resource('customers', CustomerController::class);
        Route::get('customers/{customer}/communications', [CustomerCommunicationController::class, 'index'])->name('customers.communications.index');
        Route::post('customers/{customer}/communications', [CustomerCommunicationController::class, 'store'])->middleware('throttle:10,1')->name('customers.communications.store');

        Route::resource('waivers', ServiceWaiverController::class)
            ->parameters(['waivers' => 'serviceWaiver'])
            ->except(['edit']);
        Route::post('waivers/{serviceWaiver}/customer', [ServiceWaiverController::class, 'createCustomer'])->name('waivers.create-customer');
        Route::post('waivers/{serviceWaiver}/renew', [ServiceWaiverController::class, 'renew'])->name('waivers.renew');
        Route::post('waivers/{serviceWaiver}/shipping-instructions', [ServiceWaiverController::class, 'shippingInstructions'])
            ->name('waivers.shipping-instructions');

        Route::resource('submissions', SubmissionController::class)->except(['edit']);
        Route::post('submissions/{submission}/waiver', [SubmissionWaiverController::class, 'store'])->name('submissions.waiver.store');
        Route::post('submissions/{submission}/portal-link', [SubmissionPortalLinkController::class, 'store'])
            ->name('submissions.portal-link.store');

        Route::get('catalog/cards', [CatalogCardController::class, 'index'])->name('catalog.cards.index');

        Route::get('estimates/waivers', [EstimateController::class, 'waivers'])
            ->middleware('throttle:60,1')
            ->name('estimates.waivers');
        Route::resource('estimates', EstimateController::class)->except(['edit']);
        Route::post('estimates/{estimate}/submission', [EstimateSubmissionController::class, 'store'])->name('estimates.submission.store');
        Route::post('estimates/{estimate}/waiver', [EstimateWaiverController::class, 'store'])->name('estimates.waiver.store');
        Route::post('estimates/{estimate}/waiver/send', [EstimateWaiverController::class, 'send'])
            ->middleware('throttle:5,1')
            ->name('estimates.waiver.send');
        Route::post('estimates/{estimate}/send', [EstimateController::class, 'send'])
            ->middleware('throttle:5,1')
            ->name('estimates.send');
        Route::post('estimates/{estimate}/publish', [EstimateController::class, 'publish'])->name('estimates.publish');
        Route::post('estimates/{estimate}/roster', [EstimateController::class, 'import'])
            ->name('estimates.roster');

        Route::post('cards/identifiers', [CardIdentifierController::class, 'selected'])->name('cards.identifiers');
        Route::get('cards', [CardController::class, 'index'])->name('cards.index');

        Route::resource('submissions.cards', CardController::class)->only(['store', 'edit', 'update', 'destroy']);
        Route::resource('submissions.cards.repair-steps', CardRepairStepController::class)->only(['store', 'update', 'destroy'])->parameters(['repair-steps' => 'repairStep']);
        Route::put('submissions/{submission}/cards/{card}/treatment-worksheet', [CardTreatmentController::class, 'worksheet'])->name('submissions.cards.treatment-worksheet');
        Route::resource('submissions.cards.treatments', CardTreatmentController::class)->only(['store', 'update']);
        Route::get('submissions/{submission}/cards/{card}/photos', [CardPhotoController::class, 'index'])
            ->name('submissions.cards.photos.index');
        Route::post('submissions/{submission}/cards/{card}/photos', [CardPhotoController::class, 'store'])->name('submissions.cards.photos.store');
        Route::delete('submissions/{submission}/cards/{card}/photos/{media}', [CardPhotoController::class, 'destroy'])
            ->name('submissions.cards.photos.destroy');
        Route::post('submissions/{submission}/cards/{card}/photos/{media}/marks', [CardPhotoMarkController::class, 'store'])
            ->name('submissions.cards.photos.marks.store');
        Route::patch('submissions/{submission}/cards/{card}/photos/{media}/marks/{mark}', [CardPhotoMarkController::class, 'update'])
            ->name('submissions.cards.photos.marks.update');
        Route::delete('submissions/{submission}/cards/{card}/photos/{media}/marks/{mark}', [CardPhotoMarkController::class, 'destroy'])
            ->name('submissions.cards.photos.marks.destroy');
        Route::post('submissions/{submission}/cards/{card}/customer-photos', [CardCustomerPhotoController::class, 'store'])
            ->name('submissions.cards.customer-photos.store');
        Route::delete('submissions/{submission}/cards/{card}/customer-photos/{media}', [CardCustomerPhotoController::class, 'destroy'])
            ->name('submissions.cards.customer-photos.destroy');

        Route::resource('submissions.payments', PaymentController::class)->only(['store', 'update', 'destroy']);
        Route::resource('submissions.shipments', ShipmentController::class)->only(['store', 'update', 'destroy']);

        Route::get('submissions/{submission}/identifiers', CardIdentifierController::class)
            ->name('submissions.identifiers');
        Route::get('submissions/{submission}/invoice', [InvoiceController::class, 'create'])->name('submissions.invoice.create');
        Route::post('submissions/{submission}/invoice', [InvoiceController::class, 'store'])->name('submissions.invoice.store');

        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('payments', [PaymentController::class, 'storeOneOff'])->name('payments.store');
        Route::patch('payments/{payment}', [PaymentController::class, 'updateOneOff'])->name('payments.update');
        Route::delete('payments/{payment}', [PaymentController::class, 'destroyOneOff'])->name('payments.destroy');

        Route::resource('expenses', ExpenseController::class)->except(['show']);
        Route::resource('todos', TodoController::class)->only(['index', 'store', 'update', 'destroy'])
            ->middleware(EnsureTodosEnabled::class);
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
