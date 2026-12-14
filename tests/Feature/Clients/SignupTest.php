<?php

use App\Actions\Clients\DescribeActivity;
use App\Actions\Clients\Onboard;
use App\Actions\Clients\SetPassword;
use App\Enums\ClientGoal;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs($this->trainer = User::factory()->create(['name' => 'Ana Personal']));
    $this->client = Client::factory()->assignedTo($this->trainer)->create([
        'name' => 'João Silva',
        'phone' => '(11) 98888-7777',
        'email' => null,
        'birth_date' => '1990-05-10',
        'goal' => null,
        'consent_at' => null,
    ]);
});

function signedUp(Client $client): Client
{
    return Client::query()->withoutGlobalScopes()->findOrFail($client->id);
}

/**
 * @return list<string>
 */
function historyOf(Client $client): array
{
    return Activity::query()
        ->where('subject_type', $client->getMorphClass())
        ->where('subject_id', $client->id)
        ->oldest('id')
        ->get()
        ->map(fn (Activity $activity) => app(DescribeActivity::class)->handle($activity))
        ->filter()
        ->values()
        ->all();
}

describe('the client link', function () {
    it('is one button on the profile, sent on WhatsApp or by e-mail', function () {
        $this->client->update(['email' => 'joao@example.com']);

        Livewire::test('pages::clients.access-panel', ['client' => $this->client])
            ->assertSeeHtml('data-test="client-access-off"')
            ->assertSee('Client link')
            ->call('createLink')
            ->assertSeeHtml('data-test="client-access-url"')
            ->assertSeeHtml('href="https://wa.me/5511988887777?text=')
            ->assertSeeHtml('href="mailto:joao@example.com?subject=')
            ->assertSee(rawurlencode('Finish your sign-up and create your password'), false);
    });

    it('leaves WhatsApp out when the phone is not one, and e-mail out without an address', function () {
        $this->client->update(['whatsapp' => false]);

        Livewire::test('pages::clients.access-panel', ['client' => $this->client])
            ->call('createLink')
            ->assertSeeHtml('data-test="client-access-url"')
            ->assertDontSeeHtml('data-test="client-access-whatsapp"')
            ->assertDontSeeHtml('data-test="client-access-email"');
    });

    it('asks for a new password once the client has one', function () {
        $this->client->forceFill(['password' => 'senha-forte-1'])->save();

        Livewire::test('pages::clients.access-panel', ['client' => $this->client])
            ->call('createLink')
            ->assertSee(rawurlencode('Create a new password on this link'), false);
    });

    it('replaces the general sign-up link, which no longer exists', function () {
        Livewire::test('pages::clients.index')
            ->assertDontSeeHtml('data-test="signup-link-open"')
            ->assertSeeHtml('data-test="new-client-button"');

        Auth::logout();
        $this->get('/cadastro/abcdefgh23')->assertNotFound();
    });

    it('marks who has not finished the sign-up on the list', function () {
        $done = Client::factory()->assignedTo($this->trainer)->create(['name' => 'Maria Souza']);
        $done->forceFill(['password' => 'senha-forte-1'])->save();

        $html = Livewire::test('pages::clients.index')
            ->assertSeeInOrder(['João Silva', 'Sign-up pending', 'Maria Souza'])
            ->html();

        expect(substr_count($html, 'data-test="client-pending"'))->toBe(1);
    });
});

describe('the sign-up', function () {
    it('opens with what the personal typed, without login, and stays out of search engines', function () {
        $params = accessParams($this->client);
        Auth::logout();

        $this->get(route('client.access', $params))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Hi, João!')
            ->assertSee('Finish your sign-up to train with Ana Personal');

        Livewire::test('pages::client.access', $params)
            ->assertSet('step', 'about')
            ->assertSet('form.name', 'João Silva')
            ->assertSet('form.phone', '(11) 98888-7777')
            ->assertSet('form.birthDate', '1990-05-10')
            ->assertSee('Step 1 of 5');
    });

    it('updates the client, signs them in with the password they chose, and closes the link', function () {
        $params = accessParams($this->client);
        Auth::logout();

        $page = Livewire::test('pages::client.access', $params)
            ->set('form.email', 'Joao@Example.com')
            ->set('form.goals', ['gain_muscle'])
            ->set('form.consent', true)
            ->set('form.injuries', 'no');

        foreach (range(1, 4) as $i) {
            $page->call('next')->assertHasNoErrors();
        }

        $page->assertSet('step', 'password')
            ->set('form.password', 'senha-forte-1')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="access-sent"')
            ->assertDispatched('password-saved');

        $client = signedUp($this->client);
        expect($client->hasAccess())->toBeTrue()
            ->and(Hash::check('senha-forte-1', $client->password))->toBeTrue()
            ->and($client->email)->toBe('joao@example.com')
            ->and($client->goals->all())->toBe([ClientGoal::GainMuscle])
            ->and($client->consent_at)->not->toBeNull()
            ->and($client->notes()->count())->toBe(0)
            ->and(auth('client')->id())->toBe($client->id)
            ->and(SetPassword::clientFor($params['client'], $params['token']))->toBeNull();

        expect(historyOf($client))->toBe([
            'Client registered',
            'Finished the sign-up on their link',
            'Health consent given by the client at sign-up',
        ]);
    });

    it('needs a phone or an e-mail, and takes either', function () {
        Auth::logout();

        onboardingAt($this->client, 'about')
            ->set('form.phone', '')
            ->call('next')
            ->assertHasErrors(['form.phone' => 'required_without'])
            ->assertHasNoErrors(['form.email'])
            ->assertSee('Add a phone or an e-mail so Ana Personal can reach you.')
            ->set('form.email', 'joao@example.com')
            ->call('next')
            ->assertHasNoErrors()
            ->assertSet('step', 'goals');
    });

    it('checks each step before the next, and keeps what was typed going back', function () {
        Auth::logout();

        Livewire::test('pages::client.access', accessParams($this->client))
            ->assertDontSeeHtml('data-test="step-back"')
            ->set('form.name', '')
            ->call('next')
            ->assertHasErrors(['form.name' => 'required'])
            ->assertSet('step', 'about')
            ->set('form.name', 'João Pedro Silva')
            ->call('next')
            ->assertHasNoErrors()
            ->assertSet('step', 'goals')
            ->assertSee('Step 2 of 5')
            ->assertSeeHtml('data-test="goal-picker"')
            ->call('back')
            ->assertSet('step', 'about')
            ->assertSet('form.name', 'João Pedro Silva');
    });

    it('brings the client back to the step with the problem when sending fails', function () {
        Auth::logout();

        onboardingAt($this->client, 'password')
            ->set('form.name', '')
            ->set('form.password', 'senha-forte-1')
            ->call('save')
            ->assertHasErrors(['form.name' => 'required'])
            ->assertSet('step', 'about')
            ->assertSeeHtml('data-test="client-name"');

        expect(signedUp($this->client)->hasAccess())->toBeFalse();
    });

    it('asks the consent in its own step, before the health question', function () {
        Auth::logout();

        onboardingAt($this->client, 'consent', ['consent' => false])
            ->assertSeeHtml('data-test="access-consent"')
            ->assertDontSeeHtml('data-test="access-injuries"')
            ->call('next')
            ->assertHasErrors(['form.consent' => 'accepted'])
            ->assertSee('Tick the authorization to send your sign-up.')
            ->assertSet('step', 'consent')
            ->set('form.consent', true)
            ->call('next')
            ->assertSet('step', 'health')
            ->assertSeeHtml('data-test="access-injuries"');
    });

    it('never records a sign-up without the consent, even past the page', function () {
        $params = accessParams($this->client);

        expect(fn () => app(Onboard::class)->handle($params['client'], $params['token'], ['name' => 'João Silva', 'consent' => false, 'password' => 'senha-forte-1']))
            ->toThrow(InvalidArgumentException::class);

        expect(signedUp($this->client)->hasAccess())->toBeFalse();
    });

    it('has the legal guardian authorize for a minor', function () {
        $this->client->update(['birth_date' => now()->subYears(15)->toDateString()]);
        Auth::logout();

        onboardingAt($this->client, 'consent')->assertSee('I am the legal guardian');

        onboardingAt($this->client, 'password')
            ->set('form.password', 'senha-forte-1')
            ->call('save')
            ->assertHasNoErrors();

        $consent = Activity::query()->where('event', 'consent_recorded')->where('subject_id', $this->client->id)->sole();
        expect($consent->getProperty('by_guardian'))->toBeTrue()
            ->and(app(DescribeActivity::class)->handle($consent))->toBe('Health consent given at sign-up by the legal guardian');
    });

    it('moves on as soon as the client says no injury', function () {
        Auth::logout();

        onboardingAt($this->client, 'health', ['injuries' => ''])
            ->assertDontSeeHtml('data-test="access-health"')
            ->call('next')
            ->assertHasErrors(['form.injuries' => 'required'])
            ->set('form.injuries', 'no')
            ->assertSet('step', 'password');
    });

    it('opens a field to tell the injury when the client says yes, and keeps it in a note', function () {
        Auth::logout();

        onboardingAt($this->client, 'health', ['injuries' => ''])
            ->set('form.injuries', 'yes')
            ->assertSet('step', 'health')
            ->assertSeeHtml('data-test="access-health"')
            ->call('next')
            ->assertHasErrors(['form.health' => 'required'])
            ->set('form.health', 'Dor no joelho ao agachar')
            ->call('next')
            ->assertSet('step', 'password')
            ->set('form.password', 'senha-forte-1')
            ->call('save')
            ->assertHasNoErrors();

        $client = signedUp($this->client);
        expect($client->notes()->sole()->body)->toBe('Told by the client at sign-up (has an injury, pain or limitation): Dor no joelho ao agachar')
            ->and(Activity::query()->where('subject_id', $client->id)->get()->toJson())->not->toContain('joelho');
    });

    it('asks which one when the client ticks Other', function () {
        Auth::logout();

        onboardingAt($this->client, 'goals')
            ->assertDontSeeHtml('data-test="access-goal"')
            ->set('form.goals', ['conditioning', 'other'])
            ->assertSeeHtml('data-test="access-goal"')
            ->call('next')
            ->assertHasErrors(['form.goal' => 'required'])
            ->set('form.goal', 'Correr uma meia maratona')
            ->call('next')
            ->assertSet('step', 'consent');
    });

    it('ends on the password, with a suggestion the device can save with the contact', function () {
        Auth::logout();

        onboardingAt($this->client, 'password')
            ->assertSeeHtml('data-test="new-password-suggest"')
            ->assertSeeHtml('autocomplete="new-password"')
            ->assertSeeHtml('autocomplete="username" value="(11) 98888-7777"')
            ->assertDontSeeHtml('data-test="turnstile"');
    });

    it('says the link closed when it was used in another tab', function () {
        Auth::logout();

        $params = accessParams($this->client);
        $first = Livewire::test('pages::client.access', $params);
        $second = Livewire::test('pages::client.access', $params);

        foreach ([[$first, 'senha-forte-1'], [$second, 'outra-senha-2']] as [$page, $password]) {
            $page->set('form.consent', true)->set('form.injuries', 'no');

            foreach (range(1, 4) as $i) {
                $page->call('next');
            }

            $page->set('form.password', $password);
        }

        $first->call('save')->assertSeeHtml('data-test="access-sent"');
        Auth::guard('client')->logout();

        $second->call('save')->assertSeeHtml('data-test="access-closed"');
        expect(Hash::check('senha-forte-1', signedUp($this->client)->password))->toBeTrue();
    });

    it('stops a connection that keeps sending', function () {
        Auth::logout();

        $page = onboardingAt($this->client, 'password')->set('form.password', 'curta');

        foreach (range(1, 10) as $i) {
            $page->call('save')->assertHasErrors(['form.password']);
        }

        $page->call('save')->assertSeeHtml('data-test="access-throttled"');

        $this->travel(61)->seconds();
        $page->call('save')->assertHasErrors(['form.password'])->assertDontSeeHtml('data-test="access-throttled"');
    });

    it('stops a connection that keeps going through the steps', function () {
        Auth::logout();

        $page = Livewire::test('pages::client.access', accessParams($this->client))->set('form.name', '');

        foreach (range(1, 60) as $i) {
            $page->call('next')->assertHasErrors(['form.name']);
        }

        $page->set('form.name', 'João Silva')
            ->call('next')
            ->assertSeeHtml('data-test="access-throttled"')
            ->assertSet('step', 'about');

        $this->travel(61)->seconds();
        $page->call('next')->assertHasNoErrors()->assertSet('step', 'goals');
    });
});
