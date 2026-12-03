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
        ->set('form.goals', ['health', 'lose_weight', 'health'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Student::query()->sole()->goals->all())->toBe([StudentGoal::LoseWeight, StudentGoal::Health]);
});

it('asks what the other goal is', function () {
    Livewire::test('pages::students.create')
        ->set('form.name', 'Carla Souza')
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
    $student = Student::factory()->ownedBy($this->trainer)->create(['goals' => ['gain_muscle']]);

    Livewire::test('pages::students.edit', ['student' => $student])
        ->assertSet('form.goals', ['gain_muscle'])
        ->set('form.goals', ['gain_muscle', 'health'])
        ->call('save')
        ->assertHasNoErrors();

    expect($student->fresh()->goals->all())->toBe([StudentGoal::GainMuscle, StudentGoal::Health]);
});

it('lets the student tick their goals on the sign-up link, and shows them on the profile', function () {
    $code = signupCodeOf($this->trainer);
    Auth::logout();

    Livewire::test('pages::shared.signup', ['code' => $code])
        ->assertSeeHtml('data-test="goal-picker"')
        ->set('form.name', 'João Silva')
        ->set('form.phone', '(11) 98888-7777')
        ->set('form.goals', ['lose_weight', 'gain_muscle'])
        ->set('form.goal', 'Perder 8 kg até março')
        ->set('form.consent', true)
        ->set('form.password', 'senha-forte-1')
        ->set('form.captcha', turnstile())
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
