<?php

use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

function passesTurnstile(string $token): bool
{
    return Validator::make([Turnstile::FIELD => $token], [Turnstile::FIELD => [new Turnstile]])->passes();
}

it('is on every public form', function (Closure $url) {
    $this->get($url())
        ->assertOk()
        ->assertSee('data-test="turnstile"', false);
})->with([
    'personal login' => fn () => route('login'),
    'personal sign-up' => fn () => route('register'),
    'forgotten password' => fn () => route('password.request'),
    'student login' => fn () => route('student.login'),
]);

it('is on the last step of the student sign-up link', function () {
    $code = signupCodeOf(User::factory()->create());
    auth()->logout();

    signupAt($code, 'password')->assertSeeHtml('data-test="turnstile"');
});

it('keeps the personal\'s forms shut without a solved captcha', function (?bool $solved) {
    Http::preventStrayRequests();
    Notification::fake();
    $user = User::factory()->withoutTwoFactor()->create();
    $captcha = $solved === null ? [] : [Turnstile::FIELD => turnstile($solved)];

    $this->post(route('login.store'), [...$captcha, 'email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(Turnstile::FIELD);
    $this->assertGuest();

    $this->post(route('register.store'), [...$captcha, 'name' => 'Maria Souza', 'email' => 'maria@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertSessionHasErrors(Turnstile::FIELD);
    expect(User::where('email', 'maria@example.com')->exists())->toBeFalse();

    $this->post(route('password.email'), [...$captcha, 'email' => $user->email])
        ->assertSessionHasErrors(Turnstile::FIELD);
    Notification::assertNothingSent();
})->with([
    'no token' => null,
    'a token Cloudflare refuses' => false,
]);

it('checks the token with Cloudflare, using the secret key', function () {
    config(['services.turnstile.secret_key' => 'secret-key']);
    turnstile();

    expect(passesTurnstile('token-1'))->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request['secret'] === 'secret-key'
        && $request['response'] === 'token-1');
});

it('refuses when Cloudflare cannot be reached', function () {
    Http::fake(['challenges.cloudflare.com/*' => Http::failedConnection()]);

    expect(passesTurnstile('token-1'))->toBeFalse();
});

it('refuses a token too long to be one, without asking Cloudflare', function () {
    Http::preventStrayRequests();

    expect(passesTurnstile(str_repeat('a', Turnstile::MAX_LENGTH + 1)))->toBeFalse();
});
