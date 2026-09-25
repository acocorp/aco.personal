<?php

use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Adds a member to the owner's current team and switches the member into it.
 */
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

        $own = Student::factory()->ownedBy($alice)->create();
        $foreign = Student::factory()->ownedBy($bob)->create();

        $this->actingAs($alice);

        expect(Student::pluck('id')->all())->toBe([$own->id])
            ->and(Student::find($foreign->id))->toBeNull()
            ->and(Student::where('ulid', $foreign->ulid)->exists())->toBeFalse();
    });

    it('follows the current team when the user switches', function () {
        $alice = User::factory()->create();
        $personalStudent = Student::factory()->ownedBy($alice)->create();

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

        $student = Student::create(['personal_id' => $alice->id, 'name' => 'Maria']);

        expect($student->team_id)->toBe($alice->current_team_id);
    });

    it('refuses to create a student without a team', function () {
        Student::create(['personal_id' => User::factory()->create()->id, 'name' => 'Maria']);
    })->throws(LogicException::class);
});

describe('visibility inside a team', function () {
    it('shows a personal only their own students', function () {
        $owner = User::factory()->create();
        $personal = joinTeam($owner);

        $mine = Student::factory()->ownedBy($personal)->create();
        Student::factory()->ownedBy($owner)->create();

        $this->actingAs($personal);

        expect(Student::visibleTo($personal)->pluck('id')->all())->toBe([$mine->id]);
    });

    it('shows owners and admins every student of the team', function (TeamRole $role) {
        $owner = User::factory()->create();
        $viewer = $role === TeamRole::Owner ? $owner : joinTeam($owner, $role);
        $personal = joinTeam($owner);

        Student::factory()->ownedBy($personal)->count(2)->create();
        Student::factory()->ownedBy($owner)->create();

        $this->actingAs($viewer);

        expect(Student::visibleTo($viewer)->count())->toBe(3);
    })->with([TeamRole::Owner, TeamRole::Admin]);
});

describe('policy', function () {
    it('lets a personal manage their own student', function () {
        $owner = User::factory()->create();
        $personal = joinTeam($owner);
        $student = Student::factory()->ownedBy($personal)->create();

        expect($personal->can('view', $student))->toBeTrue()
            ->and($personal->can('update', $student))->toBeTrue();
    });

    it('blocks a personal from a colleague\'s student', function () {
        $owner = User::factory()->create();
        $personal = joinTeam($owner);
        $colleague = joinTeam($owner);
        $student = Student::factory()->ownedBy($colleague)->create();

        expect($personal->can('view', $student))->toBeFalse()
            ->and($personal->can('update', $student))->toBeFalse()
            ->and($personal->can('delete', $student))->toBeFalse();
    });

    it('lets the owner access any student of the team', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->ownedBy(joinTeam($owner))->create();

        expect($owner->can('update', $student))->toBeTrue();
    });

    it('blocks the owner of another team', function () {
        $student = Student::factory()->create();
        $stranger = User::factory()->create();

        expect($stranger->can('view', $student))->toBeFalse();
    });
});
