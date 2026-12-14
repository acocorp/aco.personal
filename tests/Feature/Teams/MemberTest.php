<?php

namespace Tests\Feature\Teams;

use App\Enums\AppointmentStatus;
use App\Enums\TaskAssignTo;
use App\Enums\TaskStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\Student;
use App\Models\Task;
use App\Models\TaskRule;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MemberTest extends TestCase
{
    use RefreshDatabase;

    private Team $team;

    private User $owner;

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Ana']);
        $this->admin = User::factory()->create(['name' => 'Bia']);
        $this->member = User::factory()->create(['name' => 'Caio', 'cref' => '012345-G/SP']);
        $this->team = Team::factory()->create();

        $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
        $this->team->members()->attach($this->admin, ['role' => TeamRole::Admin->value]);
        $this->team->members()->attach($this->member, ['role' => TeamRole::Member->value]);

        foreach ([$this->owner, $this->admin, $this->member] as $user) {
            $user->switchTeam($this->team);
        }
    }

    public function test_team_page_can_be_rendered(): void
    {
        $this->actingAs($this->member)
            ->get(route('teams.show', ['current_team' => $this->team->slug]))
            ->assertOk()
            ->assertSee($this->team->name)
            ->assertSee('Caio')
            ->assertSee('CREF 012345-G/SP');
    }

    public function test_team_page_switches_to_the_team_in_the_url(): void
    {
        $home = Team::factory()->create();
        $home->members()->attach($this->member, ['role' => TeamRole::Owner->value]);
        $this->member->switchTeam($home);

        $this->actingAs($this->member)
            ->get(route('teams.show', ['current_team' => $this->team->slug]))
            ->assertOk();

        $this->assertSame($this->team->id, $this->member->fresh()->current_team_id);
    }

    public function test_outsiders_cannot_see_the_team(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->get(route('teams.show', ['current_team' => $this->team->slug]))
            ->assertForbidden();
    }

    public function test_owner_sees_each_members_workload(): void
    {
        Student::factory()->assignedTo($this->member)->count(2)->create();
        Student::factory()->assignedTo($this->member)->create(['status' => 'inactive']);
        Task::factory()->create(['team_id' => $this->team->id, 'assignee_id' => $this->member->id]);

        $this->actingAs($this->owner);

        $workload = Livewire::test('pages::teams.show')
            ->assertSee('2 students')
            ->assertSee('1 open task')
            ->instance()
            ->workload;

        $this->assertSame(['students' => 2, 'sessions' => 0, 'tasks' => 1], $workload[$this->member->id]);
    }

    public function test_everyone_but_the_owner_sees_the_roster_without_workload(): void
    {
        Student::factory()->assignedTo($this->member)->create(['name' => 'Aluno do Caio']);

        $this->actingAs($this->admin);

        Livewire::test('pages::teams.show')
            ->assertSee('Caio')
            ->assertDontSee('1 student')
            ->call('open', $this->member->id)
            ->assertDontSeeHtml('data-test="member-workload"')
            ->assertDontSee('Aluno do Caio');
    }

    public function test_owner_is_told_about_students_without_a_responsible(): void
    {
        Student::factory()->assignedTo($this->owner)->create(['responsible_id' => null]);

        $this->actingAs($this->owner);
        Livewire::test('pages::teams.show')->assertSeeHtml('data-test="team-unassigned"');

        $this->actingAs($this->admin);
        Livewire::test('pages::teams.show')->assertDontSeeHtml('data-test="team-unassigned"');
    }

    public function test_member_panel_lists_their_active_students(): void
    {
        Student::factory()->assignedTo($this->member)->create(['name' => 'Davi Ativo']);
        Student::factory()->assignedTo($this->member)->create(['name' => 'Eva Inativa', 'status' => 'inactive']);

        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', $this->member->id)
            ->assertSeeHtml('data-test="member-workload"')
            ->assertSee('Davi Ativo')
            ->assertDontSee('Eva Inativa');
    }

    public function test_opening_someone_outside_the_team_fails(): void
    {
        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', User::factory()->create()->id)
            ->assertNotFound();
    }

    public function test_team_member_role_can_be_updated_by_owner(): void
    {
        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('updateMember', $this->member->id, TeamRole::Admin->value)
            ->assertHasNoErrors();

        $this->assertSame(TeamRole::Admin, $this->member->teamRole($this->team));
    }

    public function test_team_member_role_cannot_be_updated_by_non_owner(): void
    {
        $this->actingAs($this->admin);

        Livewire::test('pages::teams.show')
            ->call('updateMember', $this->member->id, TeamRole::Admin->value)
            ->assertForbidden();
    }

    public function test_nobody_becomes_owner_through_a_role_change(): void
    {
        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('updateMember', $this->member->id, TeamRole::Owner->value)
            ->assertHasErrors('role');

        $this->assertSame(TeamRole::Member, $this->member->teamRole($this->team));
    }

    public function test_team_name_can_be_changed_by_owner(): void
    {
        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->set('name', 'Studio Norte')
            ->call('rename')
            ->assertHasNoErrors()
            ->assertRedirect(route('teams.show', ['current_team' => 'studio-norte']));

        $this->assertSame('Studio Norte', $this->team->fresh()->name);
    }

    public function test_team_name_cannot_be_changed_by_members(): void
    {
        $this->actingAs($this->member);

        Livewire::test('pages::teams.show')
            ->set('name', 'Studio Norte')
            ->call('rename')
            ->assertForbidden();
    }

    public function test_member_without_students_is_removed_without_a_hand_over(): void
    {
        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', $this->member->id)
            ->call('confirmRemoval')
            ->assertDontSeeHtml('data-test="member-heir"')
            ->call('remove')
            ->assertHasNoErrors();

        $this->assertFalse($this->member->fresh()->belongsToTeam($this->team));
    }

    public function test_removing_a_member_hands_their_portfolio_over(): void
    {
        $student = Student::factory()->assignedTo($this->member)->create();
        $former = Student::factory()->assignedTo($this->member)->create();
        $former->delete();
        $upcoming = Appointment::factory()->create(['student_id' => $student->id]);
        $past = Appointment::factory()->create([
            'student_id' => $student->id,
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDays(2)->addHour(),
            'status' => AppointmentStatus::Done,
        ]);
        $open = Task::factory()->create(['team_id' => $this->team->id, 'assignee_id' => $this->member->id]);
        $done = Task::factory()->create(['team_id' => $this->team->id, 'assignee_id' => $this->member->id, 'status' => TaskStatus::Done]);
        $rule = TaskRule::create([
            'team_id' => $this->team->id,
            'trigger' => 'absent',
            'title' => 'Ligar para o aluno',
            'description' => '',
            'assign_to' => TaskAssignTo::Member,
            'assignee_id' => $this->member->id,
        ]);

        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', $this->member->id)
            ->call('confirmRemoval')
            ->assertSet('heirId', null)
            ->assertSeeHtml('data-test="member-heir"')
            ->set('heirId', $this->admin->id)
            ->call('remove')
            ->assertHasNoErrors();

        $this->assertFalse($this->member->fresh()->belongsToTeam($this->team));
        $this->assertSame($this->admin->id, $student->fresh()->responsible_id);
        $this->assertSame($this->admin->id, Student::withoutGlobalScopes()->withTrashed()->find($former->id)->responsible_id);
        $this->assertSame($this->admin->id, $upcoming->fresh()->trainer_id);
        $this->assertSame($this->member->id, $past->fresh()->trainer_id);
        $this->assertSame($this->admin->id, $open->fresh()->assignee_id);
        $this->assertSame($this->member->id, $done->fresh()->assignee_id);
        $this->assertSame($this->admin->id, $rule->fresh()->assignee_id);
    }

    public function test_removing_without_someone_leaves_students_unassigned(): void
    {
        $student = Student::factory()->assignedTo($this->member)->create();
        $upcoming = Appointment::factory()->create(['student_id' => $student->id]);
        $open = Task::factory()->create(['team_id' => $this->team->id, 'assignee_id' => $this->member->id]);

        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', $this->member->id)
            ->call('confirmRemoval')
            ->call('remove')
            ->assertHasNoErrors();

        $this->assertNull($student->fresh()->responsible_id);
        $this->assertSame($this->owner->id, $upcoming->fresh()->trainer_id);
        $this->assertSame($this->owner->id, $open->fresh()->assignee_id);
    }

    public function test_portfolio_only_goes_to_someone_in_the_team(): void
    {
        Student::factory()->assignedTo($this->member)->create();
        $outsider = User::factory()->create();

        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', $this->member->id)
            ->call('confirmRemoval')
            ->set('heirId', $outsider->id)
            ->call('remove')
            ->assertHasErrors('heirId');

        $this->assertTrue($this->member->fresh()->belongsToTeam($this->team));
    }

    public function test_team_member_cannot_be_removed_by_non_owners(): void
    {
        $this->actingAs($this->admin);

        Livewire::test('pages::teams.show')
            ->call('open', $this->member->id)
            ->call('remove')
            ->assertForbidden();

        $this->assertTrue($this->member->fresh()->belongsToTeam($this->team));
    }

    public function test_owner_cannot_be_removed(): void
    {
        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', $this->owner->id)
            ->call('remove')
            ->assertNotFound();

        $this->assertTrue($this->owner->fresh()->belongsToTeam($this->team));
    }

    public function test_removed_members_current_team_is_set_to_personal_team(): void
    {
        $personal = $this->member->teams()->where('is_personal', true)->first();

        $this->actingAs($this->owner);

        Livewire::test('pages::teams.show')
            ->call('open', $this->member->id)
            ->call('confirmRemoval')
            ->call('remove')
            ->assertHasNoErrors();

        $this->assertSame($personal->id, $this->member->fresh()->current_team_id);
    }

    public function test_leaving_a_team_leaves_their_students_unassigned(): void
    {
        $student = Student::factory()->assignedTo($this->member)->create();

        $this->actingAs($this->member);

        Livewire::test('pages::teams.index')
            ->call('leaveTeam', $this->team->id)
            ->assertHasNoErrors();

        $this->assertFalse($this->member->fresh()->belongsToTeam($this->team));
        $this->assertNull($student->fresh()->responsible_id);
    }
}
