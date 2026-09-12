<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\BusinessSettingsController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CardPhotoController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ServiceWaiverController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\SubmissionController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\WaiverController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\EnsureTeamSubscribed;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
*/

Route::get('directory', [DirectoryController::class, 'index'])->name('directory.index');
Route::get('c/{slug}', [DirectoryController::class, 'show'])->name('directory.show');

Route::middleware('signed:relative')->group(function () {
    Route::get('waiver/{serviceWaiver}', [WaiverController::class, 'show'])->name('waiver.show');
    Route::post('waiver/{serviceWaiver}/sign', [WaiverController::class, 'sign'])
        ->middleware('throttle:10,1')
        ->name('waiver.sign');
});

/*
|--------------------------------------------------------------------------
| Shop: billing is reachable even when locked out
|--------------------------------------------------------------------------
*/

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('billing', [BillingController::class, 'show'])->name('billing.show');
        Route::post('billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
        Route::post('billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
    });

/*
|--------------------------------------------------------------------------
| Shop: everything else requires an active trial or subscription
|--------------------------------------------------------------------------
*/

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class, EnsureTeamSubscribed::class])
    ->scopeBindings()
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('shop', [BusinessSettingsController::class, 'edit'])->name('shop.edit');
        Route::patch('shop', [BusinessSettingsController::class, 'update'])->name('shop.update');

        Route::resource('customers', CustomerController::class);

        Route::resource('waivers', ServiceWaiverController::class)
            ->parameters(['waivers' => 'serviceWaiver'])
            ->except(['edit']);
        Route::post('waivers/{serviceWaiver}/renew', [ServiceWaiverController::class, 'renew'])->name('waivers.renew');

        Route::resource('submissions', SubmissionController::class)->except(['edit']);

        Route::resource('submissions.cards', CardController::class)->only(['store', 'update', 'destroy']);
        Route::post('submissions/{submission}/cards/{card}/photos', [CardPhotoController::class, 'store'])->name('submissions.cards.photos.store');
        Route::delete('submissions/{submission}/cards/{card}/photos/{media}', [CardPhotoController::class, 'destroy'])
            ->name('submissions.cards.photos.destroy');

        Route::resource('submissions.payments', PaymentController::class)->only(['store', 'update', 'destroy']);
        Route::resource('submissions.shipments', ShipmentController::class)->only(['store', 'update', 'destroy']);

        Route::get('submissions/{submission}/invoice', [InvoiceController::class, 'create'])->name('submissions.invoice.create');
        Route::post('submissions/{submission}/invoice', [InvoiceController::class, 'store'])->name('submissions.invoice.store');

        Route::resource('expenses', ExpenseController::class)->except(['show']);
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
