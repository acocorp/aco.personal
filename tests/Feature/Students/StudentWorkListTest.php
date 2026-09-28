<?php

use App\Actions\Appointments\ScheduleAppointments;
use App\Actions\Programs\CreateProgram;
use App\Actions\Sessions\LogWorkoutSession;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 09:00');
    $this->actingAs($this->owner = User::factory()->create());
});

afterEach(fn () => Carbon::setTestNow());

function listPhase(Student $student, string $startsOn, int $days = 30): void
{
    app(CreateProgram::class)->handle($student, ['name' => 'Fase '.$student->name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days]);
}

it('shows where each student stands: phase, last workout and next session', function () {
    $maria = Student::factory()->ownedBy($this->owner)->create(['name' => 'Maria']);
    listPhase($maria, '2026-09-20', 60);
    app(LogWorkoutSession::class)->handle($this->owner, $maria, null, ['performedOn' => '2026-09-26', 'status' => 'done', 'items' => []]);
    app(ScheduleAppointments::class)->handle($maria, Carbon::parse('2026-09-29 07:00'), 60);

    Livewire::test('pages::students.index')
        ->assertSee(['Fase Maria', 'Ongoing', '26/09', 'Tomorrow', '07:00']);
});

it('narrows to the students that need attention, the lists the dashboard counts', function () {
    listPhase($renew = Student::factory()->ownedBy($this->owner)->create(['name' => 'Renova']), '2026-09-01');
    Student::factory()->ownedBy($this->owner)->create(['name' => 'Sem Fase']);
    listPhase($absent = Student::factory()->ownedBy($this->owner)->create(['name' => 'Sumido']), '2026-09-15', 60);
    app(LogWorkoutSession::class)->handle($this->owner, $absent, null, ['performedOn' => '2026-09-01', 'status' => 'done', 'items' => []]);

    $page = Livewire::test('pages::students.index');

    expect($page->instance()->attentionCounts)->toBe(['renovar' => 1, 'sem-fase' => 1, 'ausentes' => 1]);

    $page->set('attention', 'renovar')->assertSee('Renova')->assertDontSee('Sumido')
        ->set('attention', 'sem-fase')->assertSee('Sem Fase')->assertDontSee('Renova')
        ->set('attention', 'ausentes')->assertSee('Sumido')->assertDontSee('Sem Fase')
        ->set('attention', 'nope')->assertSee(['Renova', 'Sem Fase', 'Sumido'])
        ->call('clearFilters')->assertSet('attention', '');
});

it('filters by personal for owners in a team of several personals', function () {
    $personal = User::factory()->create(['name' => 'Colega']);
    $this->owner->currentTeam->members()->attach($personal, ['role' => TeamRole::Member->value]);
    $personal->switchTeam($this->owner->currentTeam);
    Student::factory()->ownedBy($personal->fresh())->create(['name' => 'Aluna da Colega']);
    Student::factory()->ownedBy($this->owner)->create(['name' => 'Aluno do Dono']);

    Livewire::test('pages::students.index')
        ->assertSee(['Aluna da Colega', 'Aluno do Dono', 'All personals'])
        ->set('personalFilter', $personal->id)
        ->assertSee('Aluna da Colega')
        ->assertDontSee('Aluno do Dono');
});

it('builds the WhatsApp link from a Brazilian phone', function (?string $phone, ?string $url) {
    expect((new Student(['phone' => $phone]))->whatsappUrl())->toBe($url);
})->with([
    'with DDD' => ['(11) 98765-4321', 'https://wa.me/5511987654321'],
    'with country code' => ['+55 11 98765-4321', 'https://wa.me/5511987654321'],
    'too short' => ['9876-4321', null],
    'none' => [null, null],
]);
