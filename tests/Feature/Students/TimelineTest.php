<?php

use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function teammate(User $owner): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => TeamRole::Member->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

describe('notes', function () {
    it('stores notes encrypted and shows them in the timeline', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->assignedTo($owner)->create();

        Livewire::test('pages::students.timeline-panel', ['student' => $student])
            ->set('body', 'Dor no joelho esquerdo após agachamento')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSee('Dor no joelho esquerdo após agachamento');

        $raw = DB::table('student_notes')->value('body');

        expect($raw)->not->toContain('joelho')
            ->and($student->notes()->firstOrFail()->body)->toBe('Dor no joelho esquerdo após agachamento');
    });

    it('lets the author delete their note', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->assignedTo($owner)->create();
        $note = $student->notes()->create(['author_id' => $owner->id, 'body' => 'x']);

        Livewire::test('pages::students.timeline-panel', ['student' => $student])->call('deleteNote', $note->id);

        expect($student->notes()->count())->toBe(0);
    });

    it('does not let a personal delete a note written by the owner', function () {
        $owner = User::factory()->create();
        $trainer = teammate($owner);
        $student = Student::factory()->assignedTo($trainer)->create();
        $note = $student->notes()->create(['author_id' => $owner->id, 'body' => 'nota do dono']);

        $this->actingAs($trainer);

        Livewire::test('pages::students.timeline-panel', ['student' => $student])
            ->call('deleteNote', $note->id)
            ->assertForbidden();

        expect($student->notes()->count())->toBe(1);
    });

    it('lets the owner delete any note of the team', function () {
        $owner = User::factory()->create();
        $trainer = teammate($owner);
        $student = Student::factory()->assignedTo($trainer)->create();
        $note = $student->notes()->create(['author_id' => $trainer->id, 'body' => 'x']);

        $this->actingAs($owner);

        Livewire::test('pages::students.timeline-panel', ['student' => $student])->call('deleteNote', $note->id);

        expect($student->notes()->count())->toBe(0);
    });

    it('forbids a colleague from adding notes', function () {
        $owner = User::factory()->create();
        $student = Student::factory()->assignedTo(teammate($owner))->create();
        $this->actingAs(teammate($owner));

        Livewire::test('pages::students.timeline-panel', ['student' => $student])
            ->set('body', 'intruso')
            ->call('addNote')
            ->assertForbidden();

        expect($student->notes()->count())->toBe(0);
    });
});

describe('events', function () {
    it('records restriction changes without the health note', function () {
        Http::fake(['*/api/v1/musculos' => Http::response([
            ['id' => '1', 'nome' => 'Lombar', 'slug' => 'lombar', 'grupo' => 'costas'],
        ])]);
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->assignedTo($owner)->create();

        $panel = Livewire::test('pages::students.restrictions-panel', ['student' => $student])
            ->set('target', 'muscle:lombar')
            ->set('severity', 'avoid')
            ->set('note', 'Hérnia L4-L5')
            ->call('add')
            ->assertDispatched('student-history-changed');

        $panel->call('remove', $student->restrictions()->firstOrFail()->id);

        Livewire::test('pages::students.timeline-panel', ['student' => $student])
            ->assertSee('Restriction added: Lombar (Avoid)')
            ->assertSee('Restriction removed: Lombar');

        expect(DB::table('activity_log')->pluck('properties')->implode(' '))->not->toContain('Hérnia');
    });

    it('records status changes', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->assignedTo($owner)->create();

        $student->update(['status' => StudentStatus::Inactive]);

        Livewire::test('pages::students.timeline-panel', ['student' => $student])
            ->assertSee('Status changed to Inactive')
            ->assertSee('Student registered');
    });

    it('keeps the goal out of the activity log', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $student = Student::factory()->assignedTo($owner)->create(['goal' => 'Tratar diabetes']);

        $student->update(['goal' => 'Controlar hipertensão']);

        expect(DB::table('activity_log')->get()->toJson())
            ->not->toContain('diabetes')
            ->not->toContain('hipertensão');
    });
});
