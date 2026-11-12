<?php

use App\Http\Controllers\SharedLinkController;
use App\Http\Controllers\TaskAttachmentController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\PrivateLinkHeaders;
use App\Models\ShareLink;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

// Public pages behind a share link: no login, the token is the key. All read only,
// except the sign-up form of an invited student, which writes that student once.
Route::middleware(['throttle:60,1', PrivateLinkHeaders::class])
    ->where(['token' => ShareLink::TOKEN_PATTERN, 'letter' => '[A-Z]'])
    ->group(function () {
        Route::get('c/{token}', [SharedLinkController::class, 'template'])->name('shared.template');
        Route::get('c/{token}/{letter}', [SharedLinkController::class, 'templateWorkout'])->name('shared.template.workout');
        Route::get('t/{token}', [SharedLinkController::class, 'workout'])->name('shared.workout');
        Route::livewire('a/{token}', 'pages::shared.signup')->name('shared.signup');
    });

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

        Route::livewire('students', 'pages::students.index')->name('students.index');
        Route::livewire('students/create', 'pages::students.create')->name('students.create');
        Route::livewire('students/{student}', 'pages::students.show')->name('students.show');
        Route::livewire('students/{student}/edit', 'pages::students.edit')->name('students.edit');
        Route::livewire('students/{student}/programs/create', 'pages::programs.create')->name('programs.create');
        Route::livewire('students/{student}/programs/{program}', 'pages::programs.show')->name('programs.show');
        Route::livewire('students/{student}/programs/{program}/workouts/{workout}', 'pages::workouts.show')->name('workouts.show');
        Route::livewire('students/{student}/sessions/create', 'pages::sessions.create')->name('sessions.create');

        Route::livewire('templates', 'pages::templates.index')->name('templates.index');
        Route::livewire('templates/{template}', 'pages::templates.show')->name('templates.show');
        Route::livewire('templates/{template}/workouts/{workout}', 'pages::templates.workout')->name('templates.workouts.show');

        Route::livewire('profiles', 'pages::profiles.index')->name('profiles.index');
        Route::livewire('exercises', 'pages::exercises.index')->name('exercises.index');
        Route::livewire('agenda', 'pages::agenda.index')->name('agenda.index');

        Route::livewire('tasks', 'pages::tasks.index')->name('tasks.index');
        Route::livewire('tasks/automacoes', 'pages::tasks.rules')->name('tasks.rules');
        Route::get('tasks/{task}/attachments/{attachment}', TaskAttachmentController::class)->scopeBindings()->name('tasks.attachments.show');
    });

require __DIR__.'/settings.php';
