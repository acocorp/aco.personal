<?php

use App\Http\Controllers\ClientLogoutController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\SharedLinkController;
use App\Http\Controllers\TaskAttachmentController;
use App\Http\Middleware\AuthenticateClient;
use App\Http\Middleware\EnsureOnboarded;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\PrivateLinkHeaders;
use App\Models\ShareLink;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['throttle:60,1', PrivateLinkHeaders::class])
    ->where(['token' => ShareLink::TOKEN_PATTERN, 'letter' => '[A-Z]'])
    ->group(function () {
        Route::get('c/{token}', [SharedLinkController::class, 'template'])->name('shared.template');
        Route::get('c/{token}/{letter}', [SharedLinkController::class, 'templateWorkout'])->name('shared.template.workout');
        Route::get('t/{token}', [SharedLinkController::class, 'workout'])->name('shared.workout');
        Route::livewire('autorizar/{token}', 'pages::shared.consent')->name('shared.consent');
    });

Route::middleware('throttle:10,1')
    ->prefix('auth/google')
    ->name('google.')
    ->controller(GoogleController::class)
    ->group(function () {
        Route::get('/', 'login')->middleware('guest')->name('login');
        Route::get('connect', 'connect')->middleware('auth')->name('connect');
        Route::get('callback', 'callback')->name('callback');
    });

Route::prefix('aluno')
    ->name('client.')
    ->middleware(PrivateLinkHeaders::class)
    ->group(function () {
        Route::livewire('entrar', 'pages::client.login')->middleware('throttle:60,1')->name('login');
        Route::livewire('acesso/{client}/{token}', 'pages::client.access')
            ->middleware('throttle:60,1')
            ->where(['client' => '[0-9A-Za-z]{26}', 'token' => '[0-9a-f]{64}'])
            ->name('access');
        Route::livewire('perfis', 'pages::client.profiles')->name('profiles');

        Route::middleware(AuthenticateClient::class)->group(function () {
            Route::livewire('/', 'pages::client.home')->name('home');
            Route::livewire('treino/{label}', 'pages::client.workout')->where('label', '[A-Za-z0-9]{1,3}')->name('workout');
            Route::livewire('treinar', 'pages::client.training')->name('training');
            Route::post('sair', ClientLogoutController::class)->name('logout');
        });
    });

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureOnboarded::class, EnsureTeamMembership::class])
    ->group(function () {
        Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

        Route::livewire('clients', 'pages::clients.index')->name('clients.index');
        Route::livewire('clients/create', 'pages::clients.create')->name('clients.create');
        Route::livewire('clients/{client}', 'pages::clients.show')->name('clients.show');
        Route::livewire('clients/{client}/edit', 'pages::clients.edit')->name('clients.edit');
        Route::livewire('clients/{client}/programs/create', 'pages::programs.create')->name('programs.create');
        Route::livewire('clients/{client}/programs/{program}', 'pages::programs.show')->name('programs.show');
        Route::livewire('clients/{client}/programs/{program}/workouts/{workout}', 'pages::workouts.show')->name('workouts.show');
        Route::livewire('clients/{client}/sessions/create', 'pages::sessions.create')->name('sessions.create');

        Route::livewire('templates', 'pages::templates.index')->name('templates.index');
        Route::livewire('templates/{template}', 'pages::templates.show')->name('templates.show');
        Route::livewire('templates/{template}/workouts/{workout}', 'pages::templates.workout')->name('templates.workouts.show');

        Route::livewire('team', 'pages::teams.show')->name('teams.show');
        Route::livewire('profiles', 'pages::profiles.index')->name('profiles.index');
        Route::livewire('exercises', 'pages::exercises.index')->name('exercises.index');
        Route::livewire('agenda', 'pages::agenda.index')->name('agenda.index');

        Route::livewire('tasks', 'pages::tasks.index')->name('tasks.index');
        Route::livewire('tasks/automacoes', 'pages::tasks.rules')->name('tasks.rules');
        Route::get('tasks/{task}/attachments/{attachment}', TaskAttachmentController::class)->scopeBindings()->name('tasks.attachments.show');
    });

require __DIR__.'/settings.php';
