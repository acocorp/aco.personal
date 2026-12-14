<?php

use App\Enums\TeamRole;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates the account without a team, and sends it to the onboarding', function () {
    $this->post(route('register.store'), [
        Turnstile::FIELD => turnstile(),
        'name' => 'Maria Souza',
        'email' => 'maria@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('onboarding', absolute: false));

    $user = User::where('email', 'maria@example.com')->firstOrFail();

    expect($user->current_team_id)->toBeNull()
        ->and($user->teams()->count())->toBe(0);
});

it('labels team roles in Portuguese', function () {
    app()->setLocale('pt_BR');

    expect(TeamRole::Owner->label())->toBe('Dono')
        ->and(TeamRole::Member->label())->toBe('Personal');
});
