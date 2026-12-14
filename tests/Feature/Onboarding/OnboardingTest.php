<?php

use App\Actions\Teams\Create;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function turnOnTwoFactor(User $user): void
{
    $user->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-one', 'code-two'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
}

function onboarding(User $user)
{
    return test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get(route('onboarding'));
}

describe('the gate', function () {
    it('sends an account that is not ready to the onboarding, from the app and the settings', function () {
        $user = User::factory()->withoutTwoFactor()->create();
        $this->actingAs($user);

        $this->get(route('students.index', ['current_team' => $user->currentTeam->slug]))->assertRedirect(route('onboarding'));
        $this->get(route('profile.edit'))->assertRedirect(route('onboarding'));
        $this->get(route('teams.index'))->assertRedirect(route('onboarding'));
    });

    it('opens the app once the account is ready', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard', ['current_team' => $user->currentTeam->slug]))->assertOk();
        onboarding($user)->assertRedirect(route('dashboard', ['current_team' => $user->currentTeam->slug]));
    });

    it('sends someone removed from their last team back to the team step', function () {
        $user = User::factory()->create();
        Team::query()->whereKey($user->current_team_id)->delete();

        $this->actingAs($user->fresh())->get(route('profile.edit'))->assertRedirect(route('onboarding'));
        onboarding($user->fresh())->assertSee('data-test="step-team"', false);
    });
});

describe('the steps', function () {
    it('goes in order, and picks up where it stopped', function () {
        $user = User::factory()->newcomer()->create();

        onboarding($user)->assertOk()->assertSee('data-test="step-two-factor"', false);

        turnOnTwoFactor($user);
        onboarding($user->fresh())->assertSee('data-test="step-recovery"', false)->assertSee('code-one');

        $user->forceFill(['recovery_saved_at' => now()])->save();
        onboarding($user->fresh())->assertSee('data-test="step-team"', false);

        app(Create::class)->handle($user->fresh(), 'Studio');
        onboarding($user->fresh())->assertSee('data-test="step-student"', false);
    });

    it('moves on to the recovery codes once two-factor authentication is on', function () {
        $user = User::factory()->newcomer()->create();

        $component = Livewire::actingAs($user)->test('pages::onboarding')->assertSee('data-test="step-two-factor"', false);

        turnOnTwoFactor($user);

        $component->dispatch('two-factor-enabled')->assertSee('data-test="step-recovery"', false);
    });

    it('asks to confirm the recovery codes were saved', function () {
        $user = User::factory()->newcomer()->create();
        turnOnTwoFactor($user);

        Livewire::actingAs($user)->test('pages::onboarding')
            ->call('saveRecovery')
            ->assertHasErrors('saved')
            ->set('saved', true)
            ->call('saveRecovery')
            ->assertHasNoErrors()
            ->assertSee('data-test="step-team"', false);

        expect($user->fresh()->recovery_saved_at)->not->toBeNull();
    });

    it('creates the team, owned by the trainer and not personal', function () {
        $user = User::factory()->newcomer()->create(['recovery_saved_at' => now()]);
        turnOnTwoFactor($user);

        Livewire::actingAs($user)->test('pages::onboarding')
            ->set('teamName', 'Studio Força')
            ->call('createTeam')
            ->assertHasNoErrors()
            ->assertSee('data-test="step-student"', false);

        $team = $user->fresh()->currentTeam;
        expect($team->name)->toBe('Studio Força')
            ->and($team->is_personal)->toBeFalse()
            ->and($user->fresh()->teamRole($team))->toBe(TeamRole::Owner);
    });

    it('joins the team that invited the trainer, and shows only their invitations', function () {
        $user = User::factory()->newcomer()->create(['email' => 'maria@example.com', 'recovery_saved_at' => now()]);
        turnOnTwoFactor($user);
        $invitation = TeamInvitation::factory()->create(['email' => 'Maria@Example.com', 'role' => TeamRole::Admin]);
        $other = TeamInvitation::factory()->create(['email' => 'joao@example.com']);

        Livewire::actingAs($user)->test('pages::onboarding')
            ->assertSee($invitation->team->name)
            ->assertDontSee($other->team->name)
            ->call('join', $invitation->code)
            ->assertSee('data-test="step-student"', false);

        expect($user->fresh()->current_team_id)->toBe($invitation->team_id)
            ->and($user->fresh()->teamRole($invitation->team))->toBe(TeamRole::Admin)
            ->and($invitation->fresh()->accepted_at)->not->toBeNull();
    });

    it('lets the first student wait, and finishes on the dashboard', function () {
        $user = User::factory()->create(['onboarded_at' => null]);

        Livewire::actingAs($user)->test('pages::onboarding')
            ->call('skip')
            ->assertRedirect(route('dashboard', ['current_team' => $user->currentTeam->slug]));

        expect($user->fresh()->onboarded_at)->not->toBeNull();
    });

    it('opens the student form for the first student', function () {
        $user = User::factory()->create(['onboarded_at' => null]);

        Livewire::actingAs($user)->test('pages::onboarding')
            ->call('student')
            ->assertRedirect(route('students.create', ['current_team' => $user->currentTeam->slug]));

        expect($user->fresh()->onboarded_at)->not->toBeNull();
    });
});

describe('signing in', function () {
    it('lands a trainer without a team on the onboarding, with the password already confirmed', function () {
        $user = User::factory()->newcomer()->create();

        $this->post(route('login.store'), [Turnstile::FIELD => turnstile(), 'email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('onboarding', absolute: false));

        expect(session('auth.password_confirmed_at'))->not->toBeNull();
    });

    it('asks for the codes again after two-factor authentication is turned off', function () {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test('pages::settings.security')
            ->call('disable')
            ->assertRedirect(route('onboarding'));

        expect($user->fresh()->recovery_saved_at)->toBeNull();
        onboarding($user->fresh())->assertSee('data-test="step-two-factor"', false);
    });
});
