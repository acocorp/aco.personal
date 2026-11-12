<?php

use App\Enums\StudentGoal;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs($this->personal = User::factory()->create());
});

it('saves the goals ticked by the personal, once each and in order', function () {
    Livewire::test('pages::students.create')
        ->set('name', 'Carla Souza')
        ->set('goals', ['health', 'lose_weight', 'health'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Student::query()->sole()->goals->all())->toBe([StudentGoal::LoseWeight, StudentGoal::Health]);
});

it('asks what the other goal is', function () {
    Livewire::test('pages::students.create')
        ->set('name', 'Carla Souza')
        ->set('goals', ['other'])
        ->call('save')
        ->assertHasErrors(['goal' => 'required'])
        ->assertSee('Tell what the other goal is.')
        ->set('goal', 'Voltar a jogar tênis')
        ->call('save')
        ->assertHasNoErrors();

    expect(Student::query()->sole())
        ->goals->all()->toBe([StudentGoal::Other])
        ->goal->toBe('Voltar a jogar tênis');
});

it('refuses a goal outside the list', function () {
    Livewire::test('pages::students.create')
        ->set('name', 'Carla Souza')
        ->set('goals', ['get_famous'])
        ->call('save')
        ->assertHasErrors(['goals.0']);
});

it('loads and changes the goals on the edit form', function () {
    $student = Student::factory()->ownedBy($this->personal)->create(['goals' => ['gain_muscle']]);

    Livewire::test('pages::students.edit', ['student' => $student])
        ->assertSet('goals', ['gain_muscle'])
        ->set('goals', ['gain_muscle', 'health'])
        ->call('save')
        ->assertHasNoErrors();

    expect($student->fresh()->goals->all())->toBe([StudentGoal::GainMuscle, StudentGoal::Health]);
});

it('lets the student tick their goals on the sign-up link, and shows them on the profile', function () {
    Livewire::test('pages::students.create')->set('name', 'João Silva')->call('invite');
    $student = Student::query()->sole();
    $token = $student->shareLinks()->sole()->token;
    Auth::logout();

    Livewire::test('pages::shared.signup', ['token' => $token])
        ->assertSeeHtml('data-test="goal-picker"')
        ->set('goals', ['lose_weight', 'gain_muscle'])
        ->set('goal', 'Perder 8 kg até março')
        ->call('save')
        ->assertHasNoErrors();

    $student->refresh();
    expect($student->goals->all())->toBe([StudentGoal::LoseWeight, StudentGoal::GainMuscle])
        ->and($student->goalSummary())->toBe('Lose weight · Gain muscle (hypertrophy). Perder 8 kg até março');

    $this->actingAs($this->personal);

    Livewire::test('pages::students.memory', ['student' => $student])
        ->assertSeeHtml('data-test="memory-goals"')
        ->assertSee('Lose weight')
        ->assertSee('Perder 8 kg até março');
});
