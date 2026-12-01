<?php

use App\Models\Inquiry;
use App\Models\TeamInvitation;
use App\Models\Todo;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

Schedule::command('todos:send-reminders')
    ->hourly()
    ->when(fn (): bool => Todo::enabled())
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('cards:send-treatment-reminders')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('shipping:refresh-prices')
    ->dailyAt('06:00')
    ->when(fn (): bool => Inquiry::enabled())
    ->timezone('UTC')
    ->withoutOverlapping(5)
    ->onOneServer()
    ->description('Refresh published Canada Post box prices');
