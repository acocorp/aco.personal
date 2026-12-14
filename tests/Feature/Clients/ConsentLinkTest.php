<?php

use App\Actions\Clients\DescribeActivity;
use App\Actions\Sharing\Link;
use App\Enums\TeamRole;
use App\Models\Client;
use App\Models\ProgramTemplate;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeAcoApi();
    $this->actingAs($this->trainer = User::factory()->create(['name' => 'Ana Personal']));
    $this->client = Client::factory()->assignedTo($this->trainer)->create([
        'name' => 'João Silva',
        'phone' => '(11) 98888-7777',
        'birth_date' => now()->subYears(30),
        'consent_at' => null,
    ]);
});

function consentTokenFor(Client $client): string
{
    Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
        ->call('createConsentLink')
        ->assertHasNoErrors();

    return $client->consentLinks()->latest('id')->firstOrFail()->token;
}

describe('on the profile', function () {
    it('offers the link to a client without consent, and copies the same one again', function () {
        Livewire::test('pages::clients.restrictions-panel', ['client' => $this->client])
            ->assertSeeHtml('data-test="consent-link-create"')
            ->assertDontSeeHtml('data-test="consent-link-url"')
            ->call('createConsentLink')
            ->assertSeeHtml('data-test="consent-link-url"')
            ->assertSeeHtml('data-test="consent-link-whatsapp"')
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->call('createConsentLink');

        $link = $this->client->consentLinks()->sole();

        expect($link->url())->toBe(route('shared.consent', $link->token))
            ->and($link->created_by)->toBe($this->trainer->id)
            ->and($link->expires_at->diffInHours(now()->addDays(ShareLink::CONSENT_LIFETIME_DAYS), true))->toBeLessThan(1);

        Livewire::test('pages::clients.restrictions-panel', ['client' => $this->client])
            ->assertSee($link->url(), false);
    });

    it('does not offer it once the client consented', function () {
        $this->client->update(['consent_at' => now()]);

        Livewire::test('pages::clients.restrictions-panel', ['client' => $this->client])
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->call('createConsentLink');

        expect($this->client->consentLinks()->count())->toBe(0);
    });

    it('points "What I need to know" to it', function () {
        Livewire::test('pages::clients.memory', ['client' => $this->client])
            ->assertSeeHtml('data-test="memory-consent-ask"');
    });

    it('forbids a colleague from creating it', function () {
        $colleague = User::factory()->create();
        $this->trainer->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->trainer->currentTeam);
        $this->actingAs($colleague->fresh());

        Livewire::test('pages::clients.restrictions-panel', ['client' => $this->client])
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->call('createConsentLink')
            ->assertForbidden();

        expect($this->client->consentLinks()->count())->toBe(0);
    });
});

describe('the consent page', function () {
    it('records the consent the client gives, once, without login', function () {
        $token = consentTokenFor($this->client);
        Auth::logout();

        $this->get(route('shared.consent', $token))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Hi, João!')
            ->assertSee('Ana Personal asks for your authorization');

        Livewire::test('pages::shared.consent', ['token' => $token])
            ->call('save')
            ->assertHasErrors(['consent' => 'accepted'])
            ->set('consent', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="consent-sent"');

        $record = Activity::query()->forSubject($this->client)->where('event', 'consent_recorded')->sole();

        expect($this->client->fresh()->consent_at)->not->toBeNull()
            ->and($record->causer_id)->toBeNull()
            ->and($record->getProperty('through_link'))->toBeTrue()
            ->and($record->getProperty('at_signup'))->toBeFalse()
            ->and($record->getProperty('at_creation'))->toBeFalse()
            ->and(app(DescribeActivity::class)->handle($record))->toBe('Health consent given by the client on the link');

        $this->get(route('shared.consent', $token))->assertNotFound();
    });

    it('lets the personal record restrictions afterwards', function () {
        $token = consentTokenFor($this->client);
        Auth::logout();

        Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true)->call('save');

        $this->actingAs($this->trainer);

        Livewire::test('pages::clients.restrictions-panel', ['client' => $this->client->fresh()])
            ->assertSee('Consent given by the client on '.now()->format('d/m/Y'))
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertHasNoErrors();

        expect($this->client->restrictions()->count())->toBe(1);
    });

    it('asks the legal guardian of a minor to authorize, without asking their name', function () {
        $this->client->update(['birth_date' => now()->subYears(15)]);
        $token = consentTokenFor($this->client);
        Auth::logout();

        Livewire::test('pages::shared.consent', ['token' => $token])
            ->assertSee('I am the legal guardian')
            ->assertDontSee('Legal guardian\'s name')
            ->set('consent', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="consent-sent"');

        $record = Activity::query()->forSubject($this->client)->where('event', 'consent_recorded')->sole();

        expect($record->getProperty('by_guardian'))->toBeTrue()
            ->and($record->getProperty('guardian_name'))->toBeNull()
            ->and(app(DescribeActivity::class)->handle($record))->toBe('Health consent given on the link by the legal guardian');

        $this->actingAs($this->trainer);

        Livewire::test('pages::clients.restrictions-panel', ['client' => $this->client->fresh()])
            ->assertSee('Consent given by the legal guardian on '.now()->format('d/m/Y'));
    });

    it('says the link closed to a page left open after it was used', function () {
        $token = consentTokenFor($this->client);
        Auth::logout();

        $first = Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true);
        $second = Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true);

        $first->call('save')->assertSeeHtml('data-test="consent-sent"');
        $second->call('save')->assertSeeHtml('data-test="consent-closed"');

        expect(Activity::query()->forSubject($this->client)->where('event', 'consent_recorded')->count())->toBe(1);
    });

    it('is a 404 for a wrong or expired token, or a template link', function () {
        $token = consentTokenFor($this->client);
        $templateToken = app(Link::class)->handle(ProgramTemplate::factory()->by($this->trainer)->create(), $this->trainer)->token;
        $this->client->consentLinks()->update(['expires_at' => now()->subMinute()]);
        Auth::logout();

        $this->get('/autorizar/'.str_repeat('x', ShareLink::TOKEN_LENGTH))->assertNotFound();
        $this->get(route('shared.consent', $token))->assertNotFound();
        $this->get('/autorizar/'.$templateToken)->assertNotFound();
    });

    it('can be asked again after a withdrawal', function () {
        $token = consentTokenFor($this->client);
        Auth::logout();
        Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true)->call('save');

        $this->actingAs($this->trainer);
        Livewire::test('pages::clients.restrictions-panel', ['client' => $this->client->fresh()])
            ->call('revokeConsent')
            ->assertSeeHtml('data-test="consent-link-create"');

        $again = consentTokenFor($this->client->fresh());

        expect($again)->not->toBe($token)
            ->and($this->client->consentLinks()->active()->count())->toBe(1);
    });
});
