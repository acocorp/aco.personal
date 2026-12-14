<?php

use App\Enums\StudentGoal;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs($this->trainer = User::factory()->create());
});

it('saves the goals ticked by the personal, once each and in order', function () {
    Livewire::test('pages::students.create')
        ->set('form.name', 'Carla Souza')
        ->set('form.phone', '(11) 99999-9999')
        ->set('form.goals', ['health', 'lose_weight', 'health'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Student::query()->sole()->goals->all())->toBe([StudentGoal::LoseWeight, StudentGoal::Health]);
});

it('asks what the other goal is', function () {
    Livewire::test('pages::students.create')
        ->set('form.name', 'Carla Souza')
        ->set('form.phone', '(11) 99999-9999')
        ->set('form.goals', ['other'])
        ->call('save')
        ->assertHasErrors(['form.goal' => 'required'])
        ->assertSee('Tell what the other goal is.')
        ->set('form.goal', 'Voltar a jogar tênis')
        ->call('save')
        ->assertHasNoErrors();

    expect(Student::query()->sole())
        ->goals->all()->toBe([StudentGoal::Other])
        ->goal->toBe('Voltar a jogar tênis');
});

it('refuses a goal outside the list', function () {
    Livewire::test('pages::students.create')
        ->set('form.name', 'Carla Souza')
        ->set('form.goals', ['get_famous'])
        ->call('save')
        ->assertHasErrors(['form.goals.0']);
});

it('loads and changes the goals on the edit form', function () {
    $student = Student::factory()->assignedTo($this->trainer)->create(['goals' => ['gain_muscle']]);

    Livewire::test('pages::students.edit', ['student' => $student])
        ->assertSet('form.goals', ['gain_muscle'])
        ->set('form.goals', ['gain_muscle', 'health'])
        ->call('save')
        ->assertHasNoErrors();

    expect($student->fresh()->goals->all())->toBe([StudentGoal::GainMuscle, StudentGoal::Health]);
});

it('lets the student tick their goals on their link, and shows them on the profile', function () {
    $pending = Student::factory()->assignedTo($this->trainer)->create(['name' => 'João Silva', 'goal' => null]);
    Auth::logout();

    onboardingAt($pending, 'goals')
        ->assertSeeHtml('data-test="goal-picker"')
        ->set('form.goals', ['lose_weight', 'gain_muscle'])
        ->set('form.goal', 'Perder 8 kg até março')
        ->call('next')
        ->call('next')
        ->call('next')
        ->set('form.password', 'senha-forte-1')
        ->call('save')
        ->assertHasNoErrors();

    $this->actingAs($this->trainer);
    $student = Student::query()->sole();
    expect($student->goals->all())->toBe([StudentGoal::LoseWeight, StudentGoal::GainMuscle])
        ->and($student->goalSummary())->toBe('Lose weight · Gain muscle (hypertrophy). Perder 8 kg até março');

    Livewire::test('pages::students.memory', ['student' => $student])
        ->assertSeeHtml('data-test="memory-goals"')
        ->assertSee('Lose weight')
        ->assertSee('Perder 8 kg até março');
});
