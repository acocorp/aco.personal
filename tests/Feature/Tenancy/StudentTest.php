<?php

use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function joinTeam(User $owner, TeamRole $role = TeamRole::Member): User
{
    $member = User::factory()->create();
    $team = $owner->currentTeam;

    $team->members()->attach($member, ['role' => $role->value]);
    $member->switchTeam($team);

    return $member->fresh();
}

describe('team boundary', function () {
    it('never returns students from another team', function () {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $own = Student::factory()->assignedTo($alice)->create();
        $foreign = Student::factory()->assignedTo($bob)->create();

        $this->actingAs($alice);

        expect(Student::pluck('id')->all())->toBe([$own->id])
            ->and(Student::find($foreign->id))->toBeNull()
            ->and(Student::where('ulid', $foreign->ulid)->exists())->toBeFalse();
    });

    it('follows the current team when the user switches', function () {
        $alice = User::factory()->create();
        $personalStudent = Student::factory()->assignedTo($alice)->create();

        $otherTeam = Team::factory()->create();
        $otherTeam->members()->attach($alice, ['role' => TeamRole::Member->value]);
        $alice->switchTeam($otherTeam);

        $this->actingAs($alice->fresh());

        expect(Student::find($personalStudent->id))->toBeNull();
    });

    it('fails closed without an authenticated user', function () {
        Student::factory()->create();

        expect(Student::count())->toBe(0);
    });

    it('fills team_id from the current team on create', function () {
        $alice = User::factory()->create();
        $this->actingAs($alice);

        $student = Student::create(['responsible_id' => $alice->id, 'name' => 'Maria']);

        expect($student->team_id)->toBe($alice->current_team_id);
    });

    it('refuses to create a student without a team', function () {
        Student::create(['responsible_id' => User::factory()->create()->id, 'name' => 'Maria']);
    })->throws(LogicException::class);
});

describe('visibility inside a team', function () {
    it('shows a personal only their own students', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);

        $mine = Student::factory()->assignedTo($trainer)->create();
        Student::factory()->assignedTo($owner)->create();

        $this->actingAs($trainer);

        expect(Student::visibleTo($trainer)->pluck('id')->all())->toBe([$mine->id]);
    });

    it('shows the owner every student of the team, the unassigned ones too', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);

        Student::factory()->assignedTo($trainer)->count(2)->create();
        Student::factory()->assignedTo($owner)->create();
        Student::factory()->assignedTo($owner)->create(['responsible_id' => null]);

        $this->actingAs($owner);

        expect(Student::visibleTo($owner)->count())->toBe(4);
    });

    it('shows an admin only the students they are responsible for', function () {
        $owner = User::factory()->create();
        $admin = joinTeam($owner, TeamRole::Admin);

        $mine = Student::factory()->assignedTo($admin)->create();
        Student::factory()->assignedTo($owner)->create();
        Student::factory()->assignedTo($owner)->create(['responsible_id' => null]);

        $this->actingAs($admin);

        expect(Student::visibleTo($admin)->pluck('id')->all())->toBe([$mine->id]);
    });
});

describe('responsible in the database', function () {
    it('only accepts a member of the student\'s team', function () {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        Student::factory()->assignedTo($owner)->create(['responsible_id' => $outsider->id]);
    })->throws(QueryException::class);

    it('leaves the student without a responsible when they leave the team', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $student = Student::factory()->assignedTo($trainer)->create();

        $owner->currentTeam->memberships()->where('user_id', $trainer->id)->delete();

        expect($student->fresh()->responsible_id)->toBeNull()
            ->and($student->fresh()->team_id)->toBe($owner->current_team_id);
    });

    it('leaves the student without a responsible when their account is deleted', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $student = Student::factory()->assignedTo($trainer)->create();

        $trainer->delete();

        expect($student->fresh()->responsible_id)->toBeNull();
    });
});

describe('policy', function () {
    it('lets a personal manage their own student', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $student = Student::factory()->assignedTo($trainer)->create();

        expect($trainer->can('view', $student))->toBeTrue()
            ->and($trainer->can('update', $student))->toBeTrue();
    });

    it('blocks a personal from a colleague\'s student', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $colleague = joinTeam($owner);
        $student = Student::factory()->assignedTo($colleague)->create();

        expect($trainer->can('view', $student))->toBeFalse()
            ->and($trainer->can('update', $student))->toBeFalse()
            ->and($trainer->can('delete', $student))->toBeFalse();
    });

    it('lets the owner access any student of the team', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo(joinTeam($owner))->create();

        expect($owner->can('update', $student))->toBeTrue();
    });

    it('blocks the owner of another team', function () {
        $student = Student::factory()->create();
        $stranger = User::factory()->create();

        expect($stranger->can('view', $student))->toBeFalse();
    });
});
