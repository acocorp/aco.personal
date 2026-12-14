<?php

use App\Listeners\LastLogin;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as Account;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.google.client_id' => 'client-id', 'services.google.client_secret' => 'client-secret']);
});

function fakeGoogle(array $attributes = []): void
{
    Socialite::fake('google', Account::fake([
        'id' => 'google-1',
        'name' => 'Maria Souza',
        'email' => 'maria@gmail.com',
        'email_verified' => true,
        'avatar' => null,
        ...$attributes,
    ]));
}

describe('the button', function () {
    it('is on the login and sign-up pages once Google is set up', function () {
        $this->get(route('login'))->assertSee('data-test="google-button"', false);
        $this->get(route('register'))->assertSee('data-test="google-button"', false);
    });

    it('is hidden without the Google keys', function () {
        config(['services.google.client_id' => null]);

        $this->get(route('login'))->assertDontSee('data-test="google-button"', false);
        $this->get(route('register'))->assertDontSee('data-test="google-button"', false);
    });

    it('sends the visitor to Google', function () {
        fakeGoogle();

        $this->get(route('google.login'))->assertRedirect('https://socialite.fake/google/authorize');
    });
});

describe('signing in', function () {
    it('creates the account the first time, with the email confirmed, no password and no team yet', function () {
        fakeGoogle();

        $response = $this->get(route('google.callback'));

        $user = User::query()->where('email', 'maria@gmail.com')->sole();
        expect($user->google_id)->toBe('google-1')
            ->and($user->name)->toBe('Maria Souza')
            ->and($user->hasVerifiedEmail())->toBeTrue()
            ->and($user->hasPassword())->toBeFalse()
            ->and($user->current_team_id)->toBeNull();
        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('onboarding', absolute: false));

        $this->get(route('onboarding'))->assertOk()->assertSee('data-test="step-two-factor"', false);
    });

    it('keeps the Google photo of a new account, in a bigger size', function () {
        Storage::fake('public');
        Http::fake(['lh3.googleusercontent.com/*' => Http::response('photo', 200, ['Content-Type' => 'image/jpeg'])]);
        fakeGoogle(['avatar' => 'https://lh3.googleusercontent.com/a/maria=s96-c']);

        $this->get(route('google.callback'));

        $user = User::query()->sole();
        expect($user->avatar)->toStartWith('avatars/')->toEndWith('.jpg')
            ->and($user->avatarUrl())->toEndWith($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
        Http::assertSent(fn ($request) => $request->url() === 'https://lh3.googleusercontent.com/a/maria=s256-c');
    });

    it('keeps the initials when the Google photo does not come as an image', function (int $status, string $type) {
        Storage::fake('public');
        Http::fake(['lh3.googleusercontent.com/*' => Http::response('<svg/>', $status, ['Content-Type' => $type])]);
        fakeGoogle(['avatar' => 'https://lh3.googleusercontent.com/a/maria=s96-c']);

        $this->get(route('google.callback'));

        expect(User::query()->sole()->avatar)->toBeNull();
        expect(Storage::disk('public')->allFiles())->toBeEmpty();
    })->with([
        'missing' => [404, 'text/html'],
        'svg' => [200, 'image/svg+xml'],
    ]);

    it('ties Google to the account with the same confirmed email', function () {
        $user = User::factory()->withoutTwoFactor()->create(['email' => 'maria@gmail.com']);
        fakeGoogle(['email' => 'Maria@Gmail.com']);

        $this->get(route('google.callback'));

        expect($user->fresh()->google_id)->toBe('google-1')
            ->and(User::query()->count())->toBe(1);
        $this->assertAuthenticatedAs($user);
    });

    it('leaves the photo of an account that already existed', function () {
        Http::fake();
        $user = User::factory()->withoutTwoFactor()->create(['email' => 'maria@gmail.com']);
        fakeGoogle(['avatar' => 'https://lh3.googleusercontent.com/a/maria=s96-c']);

        $this->get(route('google.callback'));

        Http::assertNothingSent();
        expect($user->fresh()->avatar)->toBeNull();
    });

    it('asks for the authenticator code when the account has two-factor authentication', function () {
        $user = User::factory()->create(['google_id' => 'google-1']);
        fakeGoogle();

        $this->get(route('google.callback'))->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
        expect(session('login.id'))->toBe($user->id)
            ->and(session(LastLogin::VIA))->toBe('google');
    });

    it('refuses a Google account without a confirmed email', function () {
        fakeGoogle(['email_verified' => false]);

        $this->get(route('google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        expect(User::query()->count())->toBe(0);
    });

    it('does not take over an account whose email was never confirmed', function () {
        $user = User::factory()->unverified()->withoutTwoFactor()->create(['email' => 'maria@gmail.com']);
        fakeGoogle();

        $this->get(route('google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        expect($user->fresh()->google_id)->toBeNull()
            ->and($user->fresh()->hasPassword())->toBeTrue();
    });

    it('refuses an email tied to another Google account', function () {
        User::factory()->create(['email' => 'maria@gmail.com', 'google_id' => 'google-2']);
        fakeGoogle();

        $this->get(route('google.callback'))->assertSessionHasErrors('google');

        $this->assertGuest();
    });

    it('goes back to the login when the visitor gives up on Google', function () {
        $this->get(route('google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
    });
});

describe('the last used badge', function () {
    it('remembers Google once the trainer signs in with it', function () {
        fakeGoogle();

        $this->get(route('google.callback'))->assertCookie(LastLogin::COOKIE, 'google');
    });

    it('marks Google on the login when the browser used it last', function () {
        $this->withCookie(LastLogin::COOKIE, 'google')
            ->get(route('login'))
            ->assertSee('data-test="google-last-used"', false);
    });

    it('is not on the login of a browser that never used Google', function () {
        $this->get(route('login'))->assertDontSee('data-test="google-last-used"', false);
    });

    it('leaves Google once the trainer signs in with the password', function () {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->withCookie(LastLogin::COOKIE, 'google')
            ->post(route('login.store'), [
                Turnstile::FIELD => turnstile(),
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertCookieExpired(LastLogin::COOKIE);
    });
});

describe('a signed-in trainer', function () {
    it('connects Google from Security, right after confirming the password', function () {
        $user = User::factory()->create();
        fakeGoogle(['id' => 'google-9']);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('security.edit'))
            ->get(route('google.connect'))
            ->assertRedirect('https://socialite.fake/google/authorize');

        $this->get(route('google.callback'))->assertRedirect(route('security.edit'));

        expect($user->fresh()->google_id)->toBe('google-9');
    });

    it('does not connect Google without a recent password confirmation', function () {
        $user = User::factory()->create();
        fakeGoogle();

        $this->actingAs($user)->get(route('google.connect'));
        $this->get(route('google.callback'))->assertSessionHasErrors('google');

        expect($user->fresh()->google_id)->toBeNull();
    });

    it('does not connect a Google account tied to someone else', function () {
        User::factory()->create(['google_id' => 'google-1']);
        $user = User::factory()->create();
        fakeGoogle();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get(route('google.connect'));
        $this->get(route('google.callback'))->assertSessionHasErrors('google');

        expect($user->fresh()->google_id)->toBeNull();
    });

    it('confirms with the Google account tied to it, and no other', function () {
        $user = User::factory()->create(['google_id' => 'google-1']);

        fakeGoogle(['id' => 'google-2']);
        $this->actingAs($user)->get(route('google.connect'));
        $this->get(route('google.callback'))->assertSessionHasErrors('google');
        expect(session('auth.password_confirmed_at'))->toBeNull();

        fakeGoogle();
        $this->get(route('google.connect'));
        $this->get(route('google.callback'))->assertSessionHasNoErrors();
        expect(session('auth.password_confirmed_at'))->not->toBeNull();
    });
});

describe('an account without a password', function () {
    it('confirms with Google instead of a password', function () {
        $user = User::factory()->create(['google_id' => 'google-1', 'password' => null]);

        $this->actingAs($user)
            ->get(route('password.confirm'))
            ->assertOk()
            ->assertSee('data-test="google-button"', false)
            ->assertDontSee('data-test="confirm-password-button"', false);
    });

    it('creates a password without the current one', function () {
        $user = User::factory()->create(['google_id' => 'google-1', 'password' => null]);

        Livewire::actingAs($user)
            ->test('pages::settings.security')
            ->set('password', 'Nova-Senha-Forte-123!')
            ->set('password_confirmation', 'Nova-Senha-Forte-123!')
            ->call('updatePassword')
            ->assertHasNoErrors()
            ->assertSet('hasPassword', true);

        expect(Hash::check('Nova-Senha-Forte-123!', $user->fresh()->password))->toBeTrue();
    });

    it('keeps Google until there is a password', function () {
        $user = User::factory()->create(['google_id' => 'google-1', 'password' => null]);

        Livewire::actingAs($user)->test('pages::settings.security')->call('disconnectGoogle')->assertHasErrors('google');
        expect($user->fresh()->google_id)->toBe('google-1');

        $withPassword = User::factory()->create(['google_id' => 'google-2']);

        Livewire::actingAs($withPassword)->test('pages::settings.security')->call('disconnectGoogle')->assertHasNoErrors();
        expect($withPassword->fresh()->google_id)->toBeNull();
    });

    it('never signs in with an empty password', function () {
        $user = User::factory()->withoutTwoFactor()->create(['password' => null]);

        $this->post(route('login.store'), [Turnstile::FIELD => turnstile(), 'email' => $user->email, 'password' => ''])
            ->assertSessionHasErrors();

        $this->assertGuest();
    });

    it('asks for a password before deleting the account', function () {
        $user = User::factory()->create(['google_id' => 'google-1', 'password' => null]);

        Livewire::actingAs($user)
            ->test('pages::settings.delete-user-modal')
            ->assertSeeHtml('data-test="delete-user-needs-password"')
            ->assertDontSeeHtml('data-test="confirm-delete-user-button"');
    });
});
