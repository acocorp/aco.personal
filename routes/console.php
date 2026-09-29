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

// Unscoped on purpose: the console sees every team. The last expired link of each
// resource stays a while, so the share dialog can say when it ended.
Schedule::call(function () {
    ShareLink::query()
        ->where('expires_at', '<', now()->subDays(ShareLink::KEEP_EXPIRED_DAYS))
        ->delete();
})->daily()->description('Delete share links expired long ago');

// Automations: open and close the teams' automated tasks to match the data.
Schedule::command('tasks:reconcile')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->when(fn () => (bool) config('tasks.automations'));
