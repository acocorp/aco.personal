<?php

use App\Actions\Clients\SetPassword;
use App\Actions\Programs\AddWorkout;
use App\Actions\Programs\Create;
use App\Enums\ClientStatus;
use App\Enums\Weekday;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Program;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00');
    $this->actingAs($this->trainer = User::factory()->create(['name' => 'Ana Personal']));
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, mixed>  $attributes
 */
function clientWithAccess(User $trainer, array $attributes = [], string $password = 'senha-forte-1'): Client
{
    $client = Client::factory()->assignedTo($trainer)->create(['name' => 'João Silva', 'phone' => '(11) 98888-7777', ...$attributes]);
    $client->forceFill(['password' => $password])->save();

    return $client;
}

function areaPhase(Client $client, string $startsOn = '2026-09-22', string $name = 'Hipertrofia'): Program
{
    return app(Create::class)->handle($client, ['name' => $name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => 30]);
}

function areaWorkout(Program $program, string $name, array $weekdays = []): Workout
{
    $workout = app(AddWorkout::class)->handle($program, $name, $weekdays);
    $workout->items()->create(['exercise_key' => 'api:squat', 'snapshot' => ['source' => 'api', 'ref' => 'squat', 'name' => 'Agachamento livre'], 'sets' => 3, 'reps' => '10']);

    return $workout;
}

function signInAs(Client $client): void
{
    Auth::logout();
    Auth::guard('client')->login($client);
}

/**
 * @return array{0: string, 1: string}
 */
function accessLinkParts(string $url): array
{
    $parts = explode('/', parse_url($url, PHP_URL_PATH));

    return [$parts[3], $parts[4]];
}

describe('signing in', function () {
    it('signs in with the e-mail, typed any way, when the client has one', function () {
        $client = clientWithAccess($this->trainer, ['phone' => null, 'email' => 'joao@example.com']);
        Auth::logout();

        Livewire::test('pages::client.login')
            ->set('contact', ' Joao@Example.COM ')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.home'));

        expect(auth('client')->id())->toBe($client->id);
    });

    it('signs in with the WhatsApp, typed any way, and the password', function () {
        $client = clientWithAccess($this->trainer);
        Auth::logout();

        Livewire::test('pages::client.login')
            ->set('contact', '+55 11 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('client.home'));

        expect(auth('client')->id())->toBe($client->id)
            ->and($client->fresh()->last_login_at)->not->toBeNull();
    });

    it('keeps the client out without a solved captcha, and asks for a new one', function () {
        clientWithAccess($this->trainer);
        Auth::logout();

        Livewire::test('pages::client.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile(passes: false))
            ->call('login')
            ->assertHasErrors(['captcha'])
            ->assertSet('captcha', '');

        expect(auth('client')->check())->toBeFalse();
    });

    it('refuses a wrong password, and waits after a few tries', function () {
        clientWithAccess($this->trainer);
        Auth::logout();

        foreach (range(1, 5) as $try) {
            Livewire::test('pages::client.login')
                ->set('contact', '(11) 98888-7777')
                ->set('password', 'errada-'.$try)
                ->set('captcha', turnstile())
                ->call('login')
                ->assertHasErrors(['password'])
                ->assertSet('password', '');
        }

        Livewire::test('pages::client.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasErrors(['contact']);

        expect(auth('client')->check())->toBeFalse();
    });

    it('does not open for an inactive client, one without a password or a removed one', function () {
        $inactive = clientWithAccess($this->trainer, ['name' => 'Inativo', 'phone' => '(11) 91111-1111', 'status' => ClientStatus::Inactive]);
        Client::factory()->assignedTo($this->trainer)->create(['phone' => '(11) 92222-2222']);
        clientWithAccess($this->trainer, ['phone' => '(11) 93333-3333'])->delete();
        Auth::logout();

        foreach (['(11) 91111-1111', '(11) 92222-2222', '(11) 93333-3333'] as $phone) {
            Livewire::test('pages::client.login')
                ->set('contact', $phone)
                ->set('password', 'senha-forte-1')
                ->set('captcha', turnstile())
                ->call('login')
                ->assertHasErrors(['password']);
        }

        expect(auth('client')->check())->toBeFalse()
            ->and($inactive->fresh()->last_login_at)->toBeNull();
    });

    it('lets one login pick whose workouts to see, among the profiles it opens', function () {
        $pedro = clientWithAccess($this->trainer, ['name' => 'Pedro Souza']);
        $lia = clientWithAccess($this->trainer, ['name' => 'Lia Souza']);
        clientWithAccess($this->trainer, ['name' => 'Outro Souza'], password: 'outra-senha-9');
        Auth::logout();

        Livewire::test('pages::client.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertRedirect(route('client.profiles'));

        expect(auth('client')->check())->toBeFalse();

        Livewire::test('pages::client.profiles')
            ->assertSee('Pedro Souza')
            ->assertSee('Lia Souza')
            ->assertDontSee('Outro Souza')
            ->call('choose', $lia->id)
            ->assertRedirect(route('client.home'));

        expect(auth('client')->id())->toBe($lia->id);

        Livewire::test('pages::client.profiles')->call('choose', $pedro->id + 100)->assertNotFound();
    });

    it('keeps the area behind the client login, not the personal\'s', function () {
        $this->get(route('client.home'))->assertRedirect(route('client.login'));
    });

    it('signs out only the client', function () {
        $client = clientWithAccess($this->trainer);
        Auth::guard('client')->login($client);

        $this->post(route('client.logout'))->assertRedirect(route('client.login'));

        expect(auth('client')->check())->toBeFalse()
            ->and(auth()->id())->toBe($this->trainer->id);
    });

    it('lets go of a client who became inactive or lost the access', function () {
        $client = clientWithAccess($this->trainer);
        $provider = Auth::guard('client')->getProvider();

        expect($provider->retrieveById($client->id)?->id)->toBe($client->id);

        $client->update(['status' => ClientStatus::Inactive]);
        expect($provider->retrieveById($client->id))->toBeNull();

        $client->update(['status' => ClientStatus::Active]);
        $client->forceFill(['password' => null])->save();
        expect($provider->retrieveById($client->id))->toBeNull();
    });
});

describe('the area', function () {
    it('shows today\'s workout, the current phase and the next sessions, only the client\'s', function () {
        $client = clientWithAccess($this->trainer);
        $phase = areaPhase($client);
        areaWorkout($phase, 'Pernas', [Weekday::Monday]);
        areaWorkout($phase, 'Costas e bíceps');
        Appointment::factory()->create(['client_id' => $client->id, 'starts_at' => now()->addDay()->setTime(7, 0), 'ends_at' => now()->addDay()->setTime(8, 0)]);

        $other = Client::factory()->assignedTo($this->trainer)->create(['name' => 'Outra Pessoa']);
        areaWorkout(areaPhase($other, name: 'Fase da outra'), 'Treino da outra');
        Appointment::factory()->create(['client_id' => $other->id, 'starts_at' => now()->addDay()->setTime(9, 30), 'ends_at' => now()->addDay()->setTime(10, 30)]);

        signInAs($client);

        Livewire::test('pages::client.home')
            ->assertSee('Hi, João!')
            ->assertSee('Your workouts with Ana Personal.')
            ->assertSeeHtml('data-test="client-today"')
            ->assertSee('Pernas')
            ->assertSee('Hipertrofia')
            ->assertSee('Costas e bíceps')
            ->assertSee('07:00–08:00')
            ->assertDontSee('Fase da outra')
            ->assertDontSee('Treino da outra')
            ->assertDontSee('09:30');
    });

    it('offers the trainer\'s WhatsApp only when the trainer marked it', function () {
        $client = clientWithAccess($this->trainer);
        signInAs($client);

        Livewire::test('pages::client.home')->assertDontSeeHtml('data-test="client-trainer-whatsapp"');

        $this->trainer->update(['phone' => '(11) 97777-6666', 'whatsapp' => true]);
        signInAs($client->fresh());

        Livewire::test('pages::client.home')
            ->assertSeeHtml('data-test="client-trainer-whatsapp"')
            ->assertSee('Talk to Ana on WhatsApp')
            ->assertSeeHtml('https://wa.me/5511977776666');
    });

    it('shows who prescribed the workout, with the CREF when there is one', function () {
        $client = clientWithAccess($this->trainer);
        areaWorkout(areaPhase($client), 'Pernas');
        signInAs($client);

        Livewire::test('pages::client.workout', ['label' => 'A'])
            ->assertSee('Prescribed by Ana Personal')
            ->assertDontSee('CREF');

        $this->trainer->update(['cref' => '012345-G/SP']);
        signInAs($client->fresh());

        Livewire::test('pages::client.workout', ['label' => 'A'])
            ->assertSee('Prescribed by Ana Personal')
            ->assertSee('CREF 012345-G/SP');
    });

    it('says the phase is not ready when there is none', function () {
        signInAs(clientWithAccess($this->trainer));

        Livewire::test('pages::client.home')->assertSeeHtml('data-test="client-no-phase"');
    });

    it('opens a workout of the current phase, and only those', function () {
        fakeAcoApi();
        $client = clientWithAccess($this->trainer);
        $old = areaPhase($client, startsOn: '2026-07-01', name: 'Adaptação');
        areaWorkout($old, 'A');
        areaWorkout($old, 'B');
        $oldC = areaWorkout($old, 'Treino antigo');
        $current = areaPhase($client);
        $legs = areaWorkout($current, 'Pernas');

        $other = Client::factory()->assignedTo($this->trainer)->create();
        areaWorkout(areaPhase($other), 'Treino da outra');

        signInAs($client);

        Livewire::test('pages::client.workout', ['label' => $legs->label])
            ->assertSee('Pernas')
            ->assertSee('Agachamento livre')
            ->assertSee('3 × 10');

        Livewire::test('pages::client.workout', ['label' => $oldC->label])->assertNotFound();
        Livewire::test('pages::client.workout', ['label' => 'Z'])->assertNotFound();
    });
});

describe('the access link', function () {
    it('is created on the profile, and opens the sign-up once', function () {
        $client = Client::factory()->assignedTo($this->trainer)->create(['name' => 'João Silva', 'phone' => '(11) 98888-7777']);

        $panel = Livewire::test('pages::clients.access-panel', ['client' => $client])
            ->assertSeeHtml('data-test="client-access-off"')
            ->call('createLink')
            ->assertSeeHtml('data-test="client-access-url"')
            ->assertSeeHtml('data-test="client-access-whatsapp"');

        [$ulid, $token] = accessLinkParts($panel->get('link'));
        expect($ulid)->toBe($client->ulid);
        Auth::logout();

        $page = Livewire::test('pages::client.access', ['client' => $ulid, 'token' => $token])
            ->assertSee('Hi, João!')
            ->assertSeeHtml('data-test="step-about"')
            ->set('form.phone', '(11) 97777-6666')
            ->set('form.consent', true)
            ->set('form.injuries', 'no');

        foreach (range(1, 4) as $i) {
            $page->call('next')->assertHasNoErrors();
        }

        $page->set('form.password', 'minha-senha-1')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="access-sent"');

        $client = Client::query()->withoutGlobalScopes()->findOrFail($client->id);
        expect($client->hasAccess())->toBeTrue()
            ->and($client->phone)->toBe('(11) 97777-6666')
            ->and($client->phone_digits)->toBe('11977776666')
            ->and(auth('client')->id())->toBe($client->id)
            ->and(SetPassword::clientFor($ulid, $token))->toBeNull();

        Auth::guard('client')->logout();
        $this->get(route('client.access', ['client' => $ulid, 'token' => $token]))->assertNotFound();
    });

    it('sets a new password when the client forgot it, and a new link cancels the old one', function () {
        $client = clientWithAccess($this->trainer);

        $first = Livewire::test('pages::clients.access-panel', ['client' => $client])
            ->assertSeeHtml('data-test="client-access-on"')
            ->call('createLink')
            ->get('link');
        $second = Livewire::test('pages::clients.access-panel', ['client' => $client])->call('createLink')->get('link');
        Auth::logout();

        expect(SetPassword::clientFor(...accessLinkParts($first)))->toBeNull();

        [$ulid, $token] = accessLinkParts($second);
        Livewire::test('pages::client.access', ['client' => $ulid, 'token' => $token])
            ->assertSee('Create a new password to see your workouts again.')
            ->assertSee('You sign in with (11) 98888-7777.')
            ->set('form.password', 'nova-senha-22')
            ->call('renew')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="access-sent"')
            ->assertDispatched('password-saved');
        Auth::guard('client')->logout();

        Livewire::test('pages::client.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'senha-forte-1')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertHasErrors(['password']);

        Livewire::test('pages::client.login')
            ->set('contact', '(11) 98888-7777')
            ->set('password', 'nova-senha-22')
            ->set('captcha', turnstile())
            ->call('login')
            ->assertRedirect(route('client.home'));
    });

    it('opens for a week', function () {
        $client = Client::factory()->assignedTo($this->trainer)->create();
        $link = Livewire::test('pages::clients.access-panel', ['client' => $client])->call('createLink')->get('link');

        $this->travel(8)->days();

        expect(SetPassword::clientFor(...accessLinkParts($link)))->toBeNull();
    });

    it('is only for who can edit the client, and only for active clients', function () {
        $client = Client::factory()->assignedTo($this->trainer)->create();
        $inactive = Client::factory()->assignedTo($this->trainer)->create(['status' => ClientStatus::Inactive]);

        Livewire::test('pages::clients.access-panel', ['client' => $inactive])
            ->assertSeeHtml('data-test="client-access-inactive"')
            ->assertDontSeeHtml('data-test="client-access-link"')
            ->call('createLink')
            ->assertForbidden();

        $this->actingAs(User::factory()->create());
        Livewire::test('pages::clients.access-panel', ['client' => $client])->assertForbidden();
    });

    it('ends the access: the password stops working', function () {
        $client = clientWithAccess($this->trainer);

        Livewire::test('pages::clients.access-panel', ['client' => $client])
            ->call('revoke')
            ->assertSeeHtml('data-test="client-access-off"');

        expect($client->fresh()->hasAccess())->toBeFalse()
            ->and(Auth::guard('client')->getProvider()->retrieveById($client->id))->toBeNull();
    });
});
