<?php

use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $personal = member($owner);
        Student::factory()->ownedBy($personal)->create(['name' => 'Ana Mine']);
        Student::factory()->ownedBy($owner)->create(['name' => 'Bruno Owner']);

        $this->actingAs($personal);

        Livewire::test('pages::students.index')
            ->assertSee('Ana Mine')
            ->assertDontSee('Bruno Owner');
    });

    it('shows the owner every student of the team', function () {
        $owner = User::factory()->create();
        Student::factory()->ownedBy(member($owner))->create(['name' => 'Ana Colleague']);

        $this->actingAs($owner);

        Livewire::test('pages::students.index')->assertSee('Ana Colleague');
    });

    it('filters by name and status', function () {
        $owner = User::factory()->create();
        Student::factory()->ownedBy($owner)->create(['name' => 'Carla Ativa']);
        Student::factory()->ownedBy($owner)->create(['name' => 'Diego Inativo', 'status' => StudentStatus::Inactive]);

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
    it('requires consent before storing health data', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::students.create')
            ->set('name', 'Maria')
            ->call('save')
            ->assertHasErrors(['consent' => 'accepted']);

        expect(Student::count())->toBe(0);
    });

    it('creates a student with consent recorded', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::students.create')
            ->set('name', 'Maria')
            ->set('birthDate', '1990-05-10')
            ->set('consent', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $student = Student::firstOrFail();

        expect($student->personal_id)->toBe($owner->id)
            ->and($student->consent_at)->not->toBeNull()
            ->and($student->birth_date->toDateString())->toBe('1990-05-10');
    });

    it('ignores a personal trying to assign the student to someone else', function () {
        $owner = User::factory()->create();
        $personal = member($owner);
        $this->actingAs($personal);

        Livewire::test('pages::students.create')
            ->set('name', 'Maria')
            ->set('personalId', $owner->id)
            ->set('consent', true)
            ->call('save')
            ->assertHasNoErrors();

        expect(Student::firstOrFail()->personal_id)->toBe($personal->id);
    });

    it('lets the owner assign a student to a team member', function () {
        $owner = User::factory()->create();
        $personal = member($owner);
        $this->actingAs($owner);

        Livewire::test('pages::students.create')
            ->set('name', 'Maria')
            ->set('personalId', $personal->id)
            ->set('consent', true)
            ->call('save')
            ->assertHasNoErrors();

        expect(Student::firstOrFail()->personal_id)->toBe($personal->id);
    });

    it('rejects assigning a student to someone outside the team', function () {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::students.create')
            ->set('name', 'Maria')
            ->set('personalId', $outsider->id)
            ->set('consent', true)
            ->call('save')
            ->assertHasErrors(['personalId']);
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
        $personal = member($owner);
        $student = Student::factory()->ownedBy(member($owner))->create();

        $this->actingAs($personal)->get(studentUrl('students.show', $student))->assertForbidden();
        $this->actingAs($personal)->get(studentUrl('students.edit', $student))->assertForbidden();
    });

    it('shows the student to their personal', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->ownedBy($owner)->create(['name' => 'Maria', 'goal' => 'Correr 10km']);

        $this->actingAs($owner)->get(studentUrl('students.show', $student))
            ->assertOk()
            ->assertSee('Maria')
            ->assertSee('Correr 10km');
    });

    it('keeps the personal when a personal edits their student', function () {
        $owner = User::factory()->create();
        $personal = member($owner);
        $student = Student::factory()->ownedBy($personal)->create();
        $this->actingAs($personal);

        Livewire::test('pages::students.edit', ['student' => $student])
            ->set('name', 'Novo Nome')
            ->set('personalId', $owner->id)
            ->set('status', 'inactive')
            ->call('save')
            ->assertHasNoErrors();

        $student->refresh();

        expect($student->name)->toBe('Novo Nome')
            ->and($student->status)->toBe(StudentStatus::Inactive)
            ->and($student->personal_id)->toBe($personal->id);
    });

    it('soft deletes a student', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->ownedBy($owner)->create();
        $this->actingAs($owner);

        Livewire::test('pages::students.edit', ['student' => $student])->call('delete');

        expect(Student::count())->toBe(0)
            ->and(Student::withTrashed()->count())->toBe(1);
    });
});
