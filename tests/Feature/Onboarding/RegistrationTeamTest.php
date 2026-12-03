<?php

use App\Enums\TeamRole;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates a personal team named after the new user, owned by them', function () {
    $this->post(route('register.store'), [
        Turnstile::FIELD => turnstile(),
        'name' => 'Maria Souza',
        'email' => 'maria@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();

    $user = User::where('email', 'maria@example.com')->firstOrFail();
    $team = $user->currentTeam;

    expect($team->name)->toBe('Maria Souza')
        ->and($team->is_personal)->toBeTrue()
        ->and($user->teamRole($team))->toBe(TeamRole::Owner);
});

it('labels team roles in Portuguese', function () {
    app()->setLocale('pt_BR');

    expect(TeamRole::Owner->label())->toBe('Dono')
        ->and(TeamRole::Member->label())->toBe('Personal');
});
