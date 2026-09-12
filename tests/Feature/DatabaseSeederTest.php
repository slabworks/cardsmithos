<?php

use App\Enums\ExpenseCategory;
use App\Enums\SubmissionStatus;
use App\Enums\TeamRole;
use App\Models\BusinessSettings;
use App\Models\Card;
use App\Models\Payment;
use App\Models\ServiceWaiver;
use App\Models\Shipment;
use App\Models\TeamInvitation;
use App\Models\User;

test('the database seeder stocks the demo shop with a full pipeline', function () {
    $this->seed();

    $owner = User::query()->where('email', 'test@example.com')->first();

    expect($owner)->not->toBeNull();

    $team = $owner->currentTeam;

    expect($team->name)->toBe('Press & Restore')
        ->and($team->members()->count())->toBe(3)
        ->and($team->customers()->count())->toBe(8)
        ->and($team->submissions()->count())->toBe(9)
        ->and($team->submissions()->where('status', SubmissionStatus::Pending)->count())->toBe(2)
        ->and($team->submissions()->where('status', SubmissionStatus::InProgress)->count())->toBe(3)
        ->and($team->submissions()->where('status', SubmissionStatus::Complete)->count())->toBe(3)
        ->and($team->submissions()->where('status', SubmissionStatus::Cancelled)->count())->toBe(1)
        ->and($team->serviceWaivers()->whereNull('signed_at')->count())->toBe(2)
        ->and($team->serviceWaivers()->whereNotNull('signed_at')->count())->toBe(8)
        ->and($team->expenses()->count())->toBe(10)
        ->and($team->invitations()->where('email', 'jamie@example.com')->exists())->toBeTrue();

    expect(Card::query()->whereIn('submission_id', $team->submissions()->select('id'))->count())->toBe(18)
        ->and(Payment::query()->whereIn('submission_id', $team->submissions()->select('id'))->count())->toBe(3)
        ->and(Shipment::query()->whereIn('submission_id', $team->submissions()->select('id'))->count())->toBe(6)
        ->and(ServiceWaiver::query()->where('team_id', $team->id)->where('expires_at', '<', now())->whereNull('signed_at')->count())->toBe(1);

    expect($team->expenses()->pluck('category')->unique()->count())->toBe(count(ExpenseCategory::cases()));

    $admin = $team->members()->where('email', 'admin@example.com')->first();

    expect(User::query()->where('email', 'admin@example.com')->first()?->currentTeam?->is($team))->toBeTrue()
        ->and($admin?->pivot->role)->toBe(TeamRole::Admin);

    expect(BusinessSettings::query()->listed()->count())->toBe(4)
        ->and(TeamInvitation::query()->where('email', $owner->email)->whereNull('accepted_at')->exists())->toBeTrue();
});

test('the demo owner can open the dashboard after seeding', function () {
    $this->seed();

    $owner = User::query()->where('email', 'test@example.com')->first();

    $this->actingAs($owner)
        ->get(route('dashboard', $owner->currentTeam))
        ->assertOk();
});
