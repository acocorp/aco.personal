<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('sends a personal without two-factor authentication to set it up before the app', function () {
    $this->actingAs(User::factory()->withoutTwoFactor()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('security.edit'));

    $this->get(route('students.index'))->assertRedirect(route('security.edit'));
});

it('opens the app once two-factor authentication is on', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk();
});

it('leaves the settings open, and says why two-factor authentication is needed', function () {
    $this->actingAs(User::factory()->withoutTwoFactor()->create());

    $this->get(route('profile.edit'))->assertOk();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertSee('data-test="two-factor-required"', false);
});

it('drops the notice once two-factor authentication is on', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertDontSee('data-test="two-factor-required"', false);
});
