<?php

use App\Actions\Sharing\Link;
use App\Actions\Students\DescribeActivity;
use App\Enums\TeamRole;
use App\Models\ProgramTemplate;
use App\Models\ShareLink;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    fakeAcoApi();
    $this->actingAs($this->trainer = User::factory()->create(['name' => 'Ana Personal']));
    $this->student = Student::factory()->assignedTo($this->trainer)->create([
        'name' => 'João Silva',
        'phone' => '(11) 98888-7777',
        'birth_date' => now()->subYears(30),
        'consent_at' => null,
    ]);
});

function consentTokenFor(Student $student): string
{
    Livewire::test('pages::students.restrictions-panel', ['student' => $student])
        ->call('createConsentLink')
        ->assertHasNoErrors();

    return $student->consentLinks()->latest('id')->firstOrFail()->token;
}

describe('on the profile', function () {
    it('offers the link to a student without consent, and copies the same one again', function () {
        Livewire::test('pages::students.restrictions-panel', ['student' => $this->student])
            ->assertSeeHtml('data-test="consent-link-create"')
            ->assertDontSeeHtml('data-test="consent-link-url"')
            ->call('createConsentLink')
            ->assertSeeHtml('data-test="consent-link-url"')
            ->assertSeeHtml('data-test="consent-link-whatsapp"')
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->call('createConsentLink');

        $link = $this->student->consentLinks()->sole();

        expect($link->url())->toBe(route('shared.consent', $link->token))
            ->and($link->created_by)->toBe($this->trainer->id)
            ->and($link->expires_at->diffInHours(now()->addDays(ShareLink::CONSENT_LIFETIME_DAYS), true))->toBeLessThan(1);

        Livewire::test('pages::students.restrictions-panel', ['student' => $this->student])
            ->assertSee($link->url(), false);
    });

    it('does not offer it once the student consented', function () {
        $this->student->update(['consent_at' => now()]);

        Livewire::test('pages::students.restrictions-panel', ['student' => $this->student])
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->call('createConsentLink');

        expect($this->student->consentLinks()->count())->toBe(0);
    });

    it('points "What I need to know" to it', function () {
        Livewire::test('pages::students.memory', ['student' => $this->student])
            ->assertSeeHtml('data-test="memory-consent-ask"');
    });

    it('forbids a colleague from creating it', function () {
        $colleague = User::factory()->create();
        $this->trainer->currentTeam->members()->attach($colleague, ['role' => TeamRole::Member->value]);
        $colleague->switchTeam($this->trainer->currentTeam);
        $this->actingAs($colleague->fresh());

        Livewire::test('pages::students.restrictions-panel', ['student' => $this->student])
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->call('createConsentLink')
            ->assertForbidden();

        expect($this->student->consentLinks()->count())->toBe(0);
    });
});

describe('the consent page', function () {
    it('records the consent the student gives, once, without login', function () {
        $token = consentTokenFor($this->student);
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

        $record = Activity::query()->forSubject($this->student)->where('event', 'consent_recorded')->sole();

        expect($this->student->fresh()->consent_at)->not->toBeNull()
            ->and($record->causer_id)->toBeNull()
            ->and($record->getProperty('through_link'))->toBeTrue()
            ->and($record->getProperty('at_signup'))->toBeFalse()
            ->and($record->getProperty('at_creation'))->toBeFalse()
            ->and(app(DescribeActivity::class)->handle($record))->toBe('Health consent given by the student on the link');

        $this->get(route('shared.consent', $token))->assertNotFound();
    });

    it('lets the personal record restrictions afterwards', function () {
        $token = consentTokenFor($this->student);
        Auth::logout();

        Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true)->call('save');

        $this->actingAs($this->trainer);

        Livewire::test('pages::students.restrictions-panel', ['student' => $this->student->fresh()])
            ->assertSee('Consent given by the student on '.now()->format('d/m/Y'))
            ->assertDontSeeHtml('data-test="consent-link-create"')
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertHasNoErrors();

        expect($this->student->restrictions()->count())->toBe(1);
    });

    it('asks the legal guardian of a minor to authorize, without asking their name', function () {
        $this->student->update(['birth_date' => now()->subYears(15)]);
        $token = consentTokenFor($this->student);
        Auth::logout();

        Livewire::test('pages::shared.consent', ['token' => $token])
            ->assertSee('I am the legal guardian')
            ->assertDontSee('Legal guardian\'s name')
            ->set('consent', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="consent-sent"');

        $record = Activity::query()->forSubject($this->student)->where('event', 'consent_recorded')->sole();

        expect($record->getProperty('by_guardian'))->toBeTrue()
            ->and($record->getProperty('guardian_name'))->toBeNull()
            ->and(app(DescribeActivity::class)->handle($record))->toBe('Health consent given on the link by the legal guardian');

        $this->actingAs($this->trainer);

        Livewire::test('pages::students.restrictions-panel', ['student' => $this->student->fresh()])
            ->assertSee('Consent given by the legal guardian on '.now()->format('d/m/Y'));
    });

    it('says the link closed to a page left open after it was used', function () {
        $token = consentTokenFor($this->student);
        Auth::logout();

        $first = Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true);
        $second = Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true);

        $first->call('save')->assertSeeHtml('data-test="consent-sent"');
        $second->call('save')->assertSeeHtml('data-test="consent-closed"');

        expect(Activity::query()->forSubject($this->student)->where('event', 'consent_recorded')->count())->toBe(1);
    });

    it('is a 404 for a wrong or expired token, or a template link', function () {
        $token = consentTokenFor($this->student);
        $templateToken = app(Link::class)->handle(ProgramTemplate::factory()->by($this->trainer)->create(), $this->trainer)->token;
        $this->student->consentLinks()->update(['expires_at' => now()->subMinute()]);
        Auth::logout();

        $this->get('/autorizar/'.str_repeat('x', ShareLink::TOKEN_LENGTH))->assertNotFound();
        $this->get(route('shared.consent', $token))->assertNotFound();
        $this->get('/autorizar/'.$templateToken)->assertNotFound();
    });

    it('can be asked again after a withdrawal', function () {
        $token = consentTokenFor($this->student);
        Auth::logout();
        Livewire::test('pages::shared.consent', ['token' => $token])->set('consent', true)->call('save');

        $this->actingAs($this->trainer);
        Livewire::test('pages::students.restrictions-panel', ['student' => $this->student->fresh()])
            ->call('revokeConsent')
            ->assertSeeHtml('data-test="consent-link-create"');

        $again = consentTokenFor($this->student->fresh());

        expect($again)->not->toBe($token)
            ->and($this->student->consentLinks()->active()->count())->toBe(1);
    });
});
