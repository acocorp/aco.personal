<?php

use App\Actions\ProfileTemplates\CreateDefaultProfileTemplates;
use App\Actions\Students\RecordHealthConsent;
use App\Enums\RestrictionSeverity;
use App\Enums\RestrictionTarget;
use App\Enums\TeamRole;
use App\Models\ProfileTemplate;
use App\Models\Student;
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
            ->toBe(collect(array_keys(CreateDefaultProfileTemplates::DEFAULTS))->sort()->values()->all());
    });

    it('applies a profile by copying its tags and keeping existing ones', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();
        $student->tags()->create(['name' => 'hipertensão']);
        $template = ProfileTemplate::where('name', 'Idoso')->firstOrFail();

        Livewire::test('pages::students.profile-panel', ['student' => $student])
            ->set('templateId', $template->id)
            ->call('applyTemplate')
            ->assertHasNoErrors();

        expect($student->fresh()->profile_template_id)->toBe($template->id)
            ->and($student->tags()->pluck('name')->all())->toBe(['equilíbrio', 'hipertensão', 'idoso', 'mobilidade']);
    });

    it('cannot apply a profile from another team', function () {
        $owner = User::factory()->create();
        $foreign = ProfileTemplate::withoutGlobalScopes()->where('team_id', User::factory()->create()->current_team_id)->firstOrFail();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();

        Livewire::test('pages::students.profile-panel', ['student' => $student])
            ->set('templateId', $foreign->id)
            ->call('applyTemplate');

        expect($student->fresh()->profile_template_id)->toBeNull()
            ->and($student->tags()->count())->toBe(0);
    });
});

describe('tags', function () {
    it('normalizes tags and ignores duplicates', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();

        Livewire::test('pages::students.profile-panel', ['student' => $student])
            ->set('newTag', '  Joelho   Sensível ')
            ->call('addTag')
            ->set('newTag', 'joelho sensível')
            ->call('addTag');

        expect($student->tags()->pluck('name')->all())->toBe(['joelho sensível']);
    });

    it('removes a tag', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();
        $tag = $student->tags()->create(['name' => 'atleta']);

        Livewire::test('pages::students.profile-panel', ['student' => $student])->call('removeTag', $tag->id);

        expect($student->tags()->count())->toBe(0);
    });

    it('forbids a colleague from changing tags', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->ownedBy(colleagueOf($owner))->create();
        $this->actingAs(colleagueOf($owner));

        Livewire::test('pages::students.profile-panel', ['student' => $student])
            ->set('newTag', 'intruso')
            ->call('addTag')
            ->assertForbidden();

        expect($student->tags()->count())->toBe(0);
    });
});

describe('restrictions', function () {
    it('records a muscle restriction with a name snapshot', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();

        Livewire::test('pages::students.restrictions-panel', ['student' => $student])
            ->set('target', 'muscle:lombar')
            ->set('severity', 'avoid')
            ->set('note', 'Hérnia L4-L5')
            ->call('add')
            ->assertHasNoErrors();

        $restriction = $student->restrictions()->firstOrFail();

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
        $student = Student::factory()->ownedBy($owner)->create();

        Livewire::test('pages::students.restrictions-panel', ['student' => $student])
            ->set('target', 'muscle_group:pernas')
            ->set('severity', 'caution')
            ->call('add')
            ->assertHasNoErrors();

        expect($student->restrictions()->firstOrFail()->target_name)->toBe('Pernas');
    });

    it('rejects a target that is not in the catalog', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();

        Livewire::test('pages::students.restrictions-panel', ['student' => $student])
            ->set('target', 'muscle:inventado')
            ->call('add')
            ->assertHasErrors(['target']);

        expect($student->restrictions()->count())->toBe(0);
    });

    it('explains when the muscle list is unavailable', function () {
        Http::fake(['*' => Http::response(null, 503)]);
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();

        Livewire::test('pages::students.restrictions-panel', ['student' => $student])
            ->assertSee('The muscle list is unavailable right now.');
    });
});

describe('health consent', function () {
    it('asks for consent before recording a restriction', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create(['consent_at' => null]);

        Livewire::test('pages::students.restrictions-panel', ['student' => $student])
            ->assertSee('No consent for health information yet')
            ->assertDontSeeHtml('data-test="restriction-add"')
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertForbidden();

        expect($student->restrictions()->count())->toBe(0);
    });

    it('records the consent with who recorded it, then allows restrictions', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create(['consent_at' => null, 'birth_date' => now()->subYears(30)]);

        Livewire::test('pages::students.consent-dialog', ['student' => $student])
            ->call('recordConsent')
            ->assertHasErrors(['consent' => 'accepted'])
            ->set('consent', true)
            ->call('recordConsent')
            ->assertHasNoErrors()
            ->assertDispatched('student-consent-changed');

        Livewire::test('pages::students.restrictions-panel', ['student' => $student->fresh()])
            ->assertSee('by '.$owner->name)
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertHasNoErrors();

        $record = Activity::query()->forSubject($student)->where('event', 'consent_recorded')->firstOrFail();

        expect($student->fresh()->consent_at)->not->toBeNull()
            ->and($record->causer_id)->toBe($owner->id)
            ->and($record->getProperty('by_guardian'))->toBeFalse()
            ->and($student->restrictions()->count())->toBe(1);
    });

    it('asks a legal guardian for the consent of a minor', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create(['consent_at' => null, 'birth_date' => now()->subYears(15)]);

        Livewire::test('pages::students.consent-dialog', ['student' => $student])
            ->assertSee('The legal guardian agreed')
            ->set('consent', true)
            ->call('recordConsent');

        expect(Activity::query()->forSubject($student)->where('event', 'consent_recorded')->firstOrFail()->getProperty('by_guardian'))->toBeTrue();
    });

    it('withdraws the consent and blocks new health information', function () {
        fakeGymApi();
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create();

        Livewire::test('pages::students.restrictions-panel', ['student' => $student])
            ->call('revokeConsent')
            ->assertDispatched('student-consent-changed')
            ->set('target', 'muscle:lombar')
            ->call('add')
            ->assertForbidden();

        expect($student->fresh()->consent_at)->toBeNull()
            ->and(Activity::query()->forSubject($student)->where('event', 'consent_revoked')->exists())->toBeTrue();
    });

    it('forbids a colleague from recording the consent', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->ownedBy($owner)->create(['consent_at' => null]);
        $this->actingAs(colleagueOf($owner));

        Livewire::test('pages::students.consent-dialog', ['student' => $student])->assertForbidden();

        expect($student->fresh()->consent_at)->toBeNull();
    });

    it('shows the consent in the student history', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->ownedBy($owner)->create(['consent_at' => null]);

        Livewire::test('pages::students.timeline-panel', ['student' => $student])
            ->assertSeeHtml('data-test="note-consent-hint"');

        app(RecordHealthConsent::class)->handle($owner, $student);

        Livewire::test('pages::students.timeline-panel', ['student' => $student->fresh()])
            ->assertSee('Health consent recorded')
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
