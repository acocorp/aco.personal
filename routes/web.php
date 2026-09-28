<?php

use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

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

        Route::livewire('profiles', 'pages::profiles.index')->name('profiles.index');
        Route::livewire('exercises', 'pages::exercises.index')->name('exercises.index');
        Route::livewire('agenda', 'pages::agenda.index')->name('agenda.index');
    });

require __DIR__.'/settings.php';
