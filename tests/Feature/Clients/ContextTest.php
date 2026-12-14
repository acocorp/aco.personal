<?php

use App\Actions\Clients\RecordHealthConsent;
use App\Actions\ProfileTemplates\CreateDefaults;
use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use App\Enums\TeamRole;
use App\Models\Client;
use App\Models\ProfileTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function fakeGymApi(): void
{
    Http::fake([
        '*/api/v1/musculos' => Http::response([
            ['id' => '1', 'nome' => 'Lombar', 'nomeEn' => 'Lower Back', 'slug' => 'lombar', 'grupo' => 'costas'],
            ['id' => '2', 'nome' => 'Quadríceps', 'nomeEn' => 'Quadriceps', 'slug' => 'quadriceps', 'grupo' => 'pernas'],
        ]),
    ]);
}

function colleagueOf(User $owner): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

describe('profile templates', function () {
    it('gives every new team the default profiles', function () {
        $user = User::factory()->create();
        $this->actingAs($user);

        expect(ProfileTemplate::pluck('name')->sort()->values()->all())
            ->toBe(collect(array_keys(CreateDefaults::DEFAULTS))->sort()->values()->all());
    });

    it('applies a profile by copying its tags and keeping existing ones', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();
        $client->tags()->create(['name' => 'hipertensão']);
        $template = ProfileTemplate::where('name', 'Idoso')->firstOrFail();

        Livewire::test('pages::clients.profile-panel', ['client' => $client])
            ->set('templateId', $template->id)
            ->call('applyTemplate')
            ->assertHasNoErrors();

        expect($client->fresh()->profile_template_id)->toBe($template->id)
            ->and($client->tags()->pluck('name')->all())->toBe(['equilíbrio', 'hipertensão', 'idoso', 'mobilidade']);
    });

    it('cannot apply a profile from another team', function () {
        $owner = User::factory()->create();
        $foreign = ProfileTemplate::withoutGlobalScopes()->where('team_id', User::factory()->create()->current_team_id)->firstOrFail();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.profile-panel', ['client' => $client])
            ->set('templateId', $foreign->id)
            ->call('applyTemplate');

        expect($client->fresh()->profile_template_id)->toBeNull()
            ->and($client->tags()->count())->toBe(0);
    });
});

describe('tags', function () {
    it('normalizes tags and ignores duplicates', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.profile-panel', ['client' => $client])
            ->set('newTag', '  Joelho   Sensível ')
            ->call('addTag')
            ->set('newTag', 'joelho sensível')
            ->call('addTag');

        expect($client->tags()->pluck('name')->all())->toBe(['joelho sensível']);
    });

    it('removes a tag', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();
        $tag = $client->tags()->create(['name' => 'atleta']);

        Livewire::test('pages::clients.profile-panel', ['client' => $client])->call('removeTag', $tag->id);

        expect($client->tags()->count())->toBe(0);
    });

    it('forbids a colleague from changing tags', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo(colleagueOf($owner))->create();
        $this->actingAs(colleagueOf($owner));

        Livewire::test('pages::clients.profile-panel', ['client' => $client])
            ->set('newTag', 'intruso')
            ->call('addTag')
            ->assertForbidden();

        expect($client->tags()->count())->toBe(0);
    });
});

describe('restrictions', function () {
    it('records a muscle restriction with a name snapshot', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->set('target', 'muscle:lombar')
            ->set('severity', 'avoid')
            ->set('note', 'Hérnia L4-L5')
            ->call('add')
            ->assertHasNoErrors();

        $restriction = $client->restrictions()->firstOrFail();

        expect($restriction->target_type)->toBe(RestrictionTarget::Muscle)
            ->and($restriction->target_slug)->toBe('lombar')
            ->and($restriction->target_name)->toBe('Lombar')
            ->and($restriction->severity)->toBe(RestrictionSeverity::Avoid)
            ->and($restriction->note)->toBe('Hérnia L4-L5');
    });

    it('records a whole-region restriction', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->set('target', 'muscle_group:pernas')
            ->set('severity', 'caution')
            ->call('add')
            ->assertHasNoErrors();

        expect($client->restrictions()->firstOrFail()->target_name)->toBe('Pernas');
    });

    it('rejects a target that is not in the catalog', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->set('target', 'muscle:inventado')
            ->call('add')
            ->assertHasErrors(['target']);

        expect($client->restrictions()->count())->toBe(0);
    });

    it('explains when the muscle list is unavailable', function () {
        Http::fake(['*' => Http::response(null, 503)]);
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->assertSee('The muscle list is unavailable right now.');
    });
});

describe('health consent', function () {
    it('asks for consent before recording a restriction, without a way for the personal to record it', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create(['consent_at' => null, 'birth_date' => now()->subYears(30)]);

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->assertSee('No consent for health information')
            ->assertSee('Only the client can authorize it.')
            ->assertDontSeeHtml('data-test="consent-open"')
            ->assertDontSeeHtml('data-test="restriction-add"')
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertForbidden();

        expect($client->restrictions()->count())->toBe(0);
    });

    it('records the consent on the personal\'s word when they add the client directly, then allows restrictions', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->set('form.birthDate', now()->subYears(30)->toDateString())
            ->call('next')
            ->assertSee('By adding the client, you confirm')
            ->call('save')
            ->assertHasNoErrors();

        $client = Client::query()->sole();
        $record = Activity::query()->forSubject($client)->where('event', 'consent_recorded')->sole();

        expect($client->consent_at)->not->toBeNull()
            ->and($record->causer_id)->toBe($owner->id)
            ->and($record->getProperty('at_creation'))->toBeTrue()
            ->and($record->getProperty('at_signup'))->toBeFalse()
            ->and($record->getProperty('by_guardian'))->toBeFalse()
            ->and($record->getProperty('terms_version'))->toBe(RecordHealthConsent::TERMS_VERSION);

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->assertSee('Consent confirmed by '.$owner->name.' when adding the client')
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertHasNoErrors();

        expect($client->restrictions()->count())->toBe(1);
    });

    it('records the legal guardian\'s consent for a minor added directly', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Pedro Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->set('form.birthDate', now()->subYears(15)->toDateString())
            ->call('save')
            ->assertHasNoErrors();

        $client = Client::query()->sole();

        expect(Activity::query()->forSubject($client)->where('event', 'consent_recorded')->sole()->getProperty('by_guardian'))->toBeTrue();

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->assertSee('Given by the legal guardian.');
    });

    it('withdraws the consent and blocks new health information', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->call('revokeConsent')
            ->assertDispatched('client-consent-changed')
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertForbidden();

        expect($client->fresh()->consent_at)->toBeNull()
            ->and(Activity::query()->forSubject($client)->where('event', 'consent_revoked')->exists())->toBeTrue();
    });

    it('forbids a colleague from withdrawing the consent', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo($owner)->create();
        $this->actingAs(colleagueOf($owner));

        Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->call('revokeConsent')
            ->assertForbidden();

        expect($client->fresh()->consent_at)->not->toBeNull();
    });

    it('shows the consent in the client history', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create(['consent_at' => null]);

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])
            ->assertSeeHtml('data-test="note-consent-hint"');

        app(RecordHealthConsent::class)->handle($owner, $client);

        Livewire::test('pages::clients.timeline-panel', ['client' => $client->fresh()])
            ->assertSee('Health consent confirmed when adding the client')
            ->assertDontSeeHtml('data-test="note-consent-hint"');
    });
});

describe('profiles page', function () {
    it('is only for owners and admins', function () {
        $owner = User::factory()->create();
        $this->actingAs(colleagueOf($owner))
            ->get(route('profiles.index', ['current_team' => $owner->currentTeam->slug]))
            ->assertForbidden();
    });

    it('creates, edits and deletes a profile', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::profiles.index')
            ->call('create')
            ->set('name', 'Gestante')
            ->set('tags', 'Gestante, cuidado, , gestante')
            ->call('save')
            ->assertHasNoErrors();

        $template = ProfileTemplate::where('name', 'Gestante')->firstOrFail();
        expect($template->tags)->toBe(['gestante', 'cuidado']);

        Livewire::test('pages::profiles.index')
            ->call('edit', $template->id)
            ->set('name', 'Gestação')
            ->call('save')
            ->assertHasNoErrors();

        expect($template->fresh()->name)->toBe('Gestação');

        Livewire::test('pages::profiles.index')->call('delete', $template->id);

        expect(ProfileTemplate::whereKey($template->id)->exists())->toBeFalse();
    });

    it('rejects a duplicate name in the same team', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::profiles.index')
            ->call('create')
            ->set('name', 'Idoso')
            ->call('save')
            ->assertHasErrors(['name' => 'unique']);
    });
});
