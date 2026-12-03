<?php

use App\Models\ShareLink;
use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

Schedule::command('catalog:warm')->dailyAt('04:00')->description('Refresh the cached exercise catalog');

Schedule::call(function () {
    ShareLink::query()
        ->where('expires_at', '<', now()->subDays(ShareLink::KEEP_EXPIRED_DAYS))
        ->delete();
})->daily()->description('Delete share links expired long ago');

Schedule::command('tasks:reconcile')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('tasks.automations'));
