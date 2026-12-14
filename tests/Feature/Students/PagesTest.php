<?php

use App\Actions\Programs\Create;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\ProfileTemplate;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function member(User $owner, TeamRole $role = TeamRole::Member): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => $role->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

function studentUrl(string $name, Student $student): string
{
    return route($name, ['current_team' => $student->team->slug, 'student' => $student->ulid]);
}

describe('listing', function () {
    it('shows a personal only their own students', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        Student::factory()->assignedTo($trainer)->create(['name' => 'Ana Mine']);
        Student::factory()->assignedTo($owner)->create(['name' => 'Bruno Owner']);

        $this->actingAs($trainer);

        Livewire::test('pages::students.index')
            ->assertSee('Ana Mine')
            ->assertDontSee('Bruno Owner');
    });

    it('shows the owner every student of the team', function () {
        $owner = User::factory()->create();
        Student::factory()->assignedTo(member($owner))->create(['name' => 'Ana Colleague']);

        $this->actingAs($owner);

        Livewire::test('pages::students.index')->assertSee('Ana Colleague');
    });

    it('filters by name and status', function () {
        $owner = User::factory()->create();
        Student::factory()->assignedTo($owner)->create(['name' => 'Carla Ativa']);
        Student::factory()->assignedTo($owner)->create(['name' => 'Diego Inativo', 'status' => StudentStatus::Inactive]);

        $this->actingAs($owner);

        Livewire::test('pages::students.index')
            ->assertSee('Carla Ativa')
            ->assertDontSee('Diego Inativo')
            ->set('status', 'inactive')
            ->assertSee('Diego Inativo')
            ->set('status', 'all')
            ->set('search', 'carla')
            ->assertSee('Carla Ativa')
            ->assertDontSee('Diego Inativo');
    });
});

describe('creating', function () {
    it('goes in steps: who they are, then the context, checking each before the next', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.create')
            ->assertSet('step', 'who')
            ->assertSee('Step 1 of 3')
            ->assertSeeHtml('data-test="step-cancel"')
            ->assertDontSeeHtml('data-test="goal-picker"')
            ->call('next')
            ->assertHasErrors(['form.name' => 'required', 'form.phone' => 'required_without'])
            ->assertSet('step', 'who')
            ->set('form.name', 'Maria Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->call('next')
            ->assertHasNoErrors()
            ->assertSet('step', 'context')
            ->assertSee('Step 2 of 3')
            ->assertSeeHtml('data-test="goal-picker"')
            ->call('back')
            ->assertSet('step', 'who')
            ->assertSet('form.name', 'Maria Souza');

        expect(Student::count())->toBe(0);
    });

    it('ends with the student\'s link, ready to send on WhatsApp or by e-mail', function () {
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::students.create')
            ->set('form.name', 'Maria Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->set('form.email', 'maria@example.com')
            ->call('next')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Step 3 of 3')
            ->assertSee('Maria Souza added')
            ->assertSeeHtml('data-test="student-access-url"')
            ->assertSeeHtml('href="https://wa.me/5511999999999?text=')
            ->assertSeeHtml('href="mailto:maria@example.com?subject=')
            ->assertSeeHtml('data-test="student-open"');

        $student = Student::firstOrFail();
        $path = explode('/', (string) parse_url((string) $page->get('link'), PHP_URL_PATH));
        expect($path[3])->toBe($student->ulid);

        Auth::logout();
        Livewire::test('pages::student.access', ['student' => $path[3], 'token' => $path[4]])
            ->assertSee('Hi, Maria!')
            ->assertSet('form.email', 'maria@example.com');
    });

    it('goes back to the step with the problem when adding fails', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->call('next')
            ->set('form.name', '')
            ->call('save')
            ->assertHasErrors(['form.name'])
            ->assertSet('step', 'who');
    });

    it('creates a student with the basics, the consent confirmed by adding them', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::students.create')
            ->set('form.name', '  Maria   Souza ')
            ->set('form.birthDate', '1990-05-10')
            ->set('form.phone', '(11) 99999-9999')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="student-created"');

        $student = Student::firstOrFail();

        expect($student->name)->toBe('Maria Souza')
            ->and($student->responsible_id)->toBe($owner->id)
            ->and($student->consent_at)->not->toBeNull()
            ->and($student->profile_template_id)->toBeNull()
            ->and($student->birth_date->toDateString())->toBe('1990-05-10');
    });

    it('applies the starting profile and copies its tags', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $template = ProfileTemplate::where('name', 'Sedentário')->firstOrFail();

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('templateId', (string) $template->id)
            ->call('save')
            ->assertHasNoErrors();

        $student = Student::firstOrFail();

        expect($student->profile_template_id)->toBe($template->id)
            ->and($student->tags()->pluck('name')->all())->toEqualCanonicalizing($template->tags);
    });

    it('rejects a profile from another team', function () {
        $other = User::factory()->create();
        $foreign = ProfileTemplate::withoutGlobalScopes()->where('team_id', $other->current_team_id)->firstOrFail();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('templateId', (string) $foreign->id)
            ->call('save')
            ->assertHasErrors(['templateId']);

        expect(Student::count())->toBe(0);
    });

    it('offers the team profiles to choose from', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->call('next')
            ->assertSee('Sedentário')
            ->assertSee('Reabilitação');
    });

    it('accepts phones with the area code, with or without a mask', function (string $phone) {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', $phone)
            ->call('save')
            ->assertHasNoErrors();
    })->with(['(11) 99999-9999', '(11) 3333-4444', '11999999999', '+55 11 99999-9999', '+1 415 555 2671']);

    it('needs a phone or an e-mail, and keeps the e-mail in lower case', function () {
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->call('save')
            ->assertHasErrors(['form.phone' => 'required_without'])
            ->assertHasNoErrors(['form.email'])
            ->assertSeeHtml('data-test="student-contact"');

        expect(substr_count($page->html(), 'Add a phone or an e-mail.'))->toBe(1);

        $page->set('form.email', 'Maria@Example.com')
            ->set('form.whatsapp', false)
            ->call('save')
            ->assertHasNoErrors();

        expect(Student::firstOrFail())
            ->email->toBe('maria@example.com')
            ->phone->toBeNull()
            ->whatsapp->toBeFalse();
    });

    it('rejects phones without the area code or with letters', function (string $phone) {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', $phone)
            ->call('save')
            ->assertHasErrors(['form.phone']);
    })->with(['99999-9999', 'ligar depois', '(11) 99999-9999 r. 22']);

    it('asks for the personal only in a team with other personals', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::students.create')->assertDontSeeHtml('data-test="student-responsible"');

        member($owner);

        Livewire::test('pages::students.create')->assertSeeHtml('data-test="student-responsible"');
    });

    it('ignores a personal trying to assign the student to someone else', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $this->actingAs($trainer);

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', $owner->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(Student::firstOrFail()->responsible_id)->toBe($trainer->id);
    });

    it('lets the owner assign a student to a team member', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $this->actingAs($owner);

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', $trainer->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(Student::firstOrFail()->responsible_id)->toBe($trainer->id);
    });

    it('rejects assigning a student to someone outside the team', function () {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('responsibleId', $outsider->id)
            ->call('save')
            ->assertHasErrors(['responsibleId']);
    });

    it('lets the owner add a student without a responsible', function () {
        $owner = User::factory()->create();
        member($owner);
        $this->actingAs($owner);

        Livewire::test('pages::students.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', null)
            ->call('save')
            ->assertHasNoErrors();

        expect(Student::firstOrFail()->responsible_id)->toBeNull();
    });

    it('keeps an admin as the responsible of the students they add', function () {
        $owner = User::factory()->create();
        $admin = member($owner, TeamRole::Admin);
        $this->actingAs($admin);

        Livewire::test('pages::students.create')
            ->assertDontSeeHtml('data-test="student-responsible"')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', $owner->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(Student::firstOrFail()->responsible_id)->toBe($admin->id);
    });

    it('goes back to where the personal came from on cancel', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $dashboard = route('dashboard', ['current_team' => $owner->currentTeam->slug]);

        Livewire::withHeaders(['Referer' => $dashboard])->test('pages::students.create')->assertSet('backUrl', $dashboard);
        Livewire::withHeaders(['Referer' => 'https://elsewhere.test/page'])->test('pages::students.create')
            ->assertSet('backUrl', route('students.index', ['current_team' => $owner->currentTeam->slug]));
    });
});

describe('viewing and editing', function () {
    it('returns 404 for a student of another team', function () {
        $student = Student::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('students.show', ['current_team' => User::latest('id')->first()->currentTeam->slug, 'student' => $student->ulid]))
            ->assertNotFound();
    });

    it('forbids a personal from opening a colleague\'s student', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $student = Student::factory()->assignedTo(member($owner))->create();

        $this->actingAs($trainer)->get(studentUrl('students.show', $student))->assertForbidden();
        $this->actingAs($trainer)->get(studentUrl('students.edit', $student))->assertForbidden();
    });

    it('shows the student to their personal', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo($owner)->create(['name' => 'Maria', 'goal' => 'Correr 10km']);

        $this->actingAs($owner)->get(studentUrl('students.show', $student))
            ->assertOk()
            ->assertSee('Maria')
            ->assertSee('Correr 10km');
    });

    it('keeps the personal when a personal edits their student', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $student = Student::factory()->assignedTo($trainer)->create();
        $this->actingAs($trainer);

        Livewire::test('pages::students.edit', ['student' => $student])
            ->set('form.name', 'Novo Nome')
            ->set('responsibleId', $owner->id)
            ->set('status', 'inactive')
            ->call('save')
            ->assertHasNoErrors();

        $student->refresh();

        expect($student->name)->toBe('Novo Nome')
            ->and($student->status)->toBe(StudentStatus::Inactive)
            ->and($student->responsible_id)->toBe($trainer->id);
    });

    it('soft deletes a student', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo($owner)->create();
        $this->actingAs($owner);

        Livewire::test('pages::students.edit', ['student' => $student])->call('delete');

        expect(Student::count())->toBe(0)
            ->and(Student::withTrashed()->count())->toBe(1);
    });
});

describe('first steps', function () {
    it('guides the personal after signing up a student', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo($owner)->create(['consent_at' => null]);

        $this->actingAs($owner)->get(studentUrl('students.show', $student))
            ->assertOk()
            ->assertSee('First steps')
            ->assertSeeHtml('data-test="first-step-phase"')
            ->assertSee(route('programs.create', ['current_team' => $owner->currentTeam->slug, 'student' => $student->ulid]), false)
            ->assertSee("\$dispatch('new-appointment', { student: '{$student->ulid}' })");
    });

    it('schedules the first session without leaving the page', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo($owner)->create(['consent_at' => null]);
        $this->actingAs($owner);

        $this->get(studentUrl('students.show', $student))->assertSeeLivewire('schedule-appointment');

        $followUp = Livewire::test('pages::students.follow-up', ['student' => $student])
            ->assertSeeHtml('data-test="first-step-session"');

        Livewire::test('schedule-appointment')
            ->call('start', now()->addDay()->toDateString(), '18:00', $student->ulid)
            ->call('schedule')
            ->assertHasNoErrors()
            ->assertDispatched('appointments-scheduled');

        $followUp->dispatch('appointments-scheduled', date: now()->addDay()->toDateString(), student: $student->ulid)
            ->assertDontSeeHtml('data-test="first-step-session"');
    });

    it('leaves once the phase and the first session are in, consent or not', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo($owner)->create(['consent_at' => null]);
        $this->actingAs($owner);
        app(Create::class)->handle($student, ['name' => 'Adaptação', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);
        Appointment::factory()->create(['student_id' => $student->id]);

        $this->get(studentUrl('students.show', $student))->assertOk()->assertDontSee('First steps');
    });

    it('is not shown for students signed up long ago', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo($owner)->create(['created_at' => now()->subDays(40)]);

        $this->actingAs($owner)->get(studentUrl('students.show', $student))->assertOk()->assertDontSee('First steps');
    });
});
