<?php

use App\Actions\Appointments\Schedule;
use App\Actions\Clients\SummarizeFrequency;
use App\Actions\Clients\SummarizeLoadProgression;
use App\Actions\Sessions\Record;
use App\Enums\AppointmentStatus;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-09-28 10:00');
    $this->actingAs($this->owner = User::factory()->create());
    $this->client = Client::factory()->assignedTo($this->owner)->create(['name' => 'Maria']);
});

afterEach(fn () => Carbon::setTestNow());

/**
 * @param  array<string, float|null>  $loads
 */
function loggedLoads(User $actor, Client $client, string $on, array $loads, string $status = 'done'): void
{
    app(Record::class)->handle($actor, $client, null, [
        'performedOn' => $on,
        'status' => $status,
        'items' => collect($loads)->map(fn (?float $kg, string $key) => [
            'workoutItemId' => null, 'exerciseKey' => $key, 'exerciseName' => ucfirst(str_replace('api:', '', $key)),
            'done' => true, 'sets' => 3, 'reps' => '10', 'loadKg' => $kg,
        ])->values()->all(),
    ]);
}

it('follows the load of each exercise over time, most done first', function () {
    loggedLoads($this->owner, $this->client, '2026-09-01', ['api:squat' => 40.0, 'api:row' => 20.0]);
    loggedLoads($this->owner, $this->client, '2026-09-10', ['api:squat' => 50.0, 'api:row' => null]);
    loggedLoads($this->owner, $this->client, '2026-09-20', ['api:squat' => 45.0]);

    $loads = app(SummarizeLoadProgression::class)->handle($this->client);

    expect($loads->pluck('key')->all())->toBe(['api:squat', 'api:row'])
        ->and($loads[0])->toMatchArray(['sessions' => 3, 'first' => 40.0, 'last' => 45.0, 'max' => 50.0, 'series' => [40.0, 50.0, 45.0]])
        ->and($loads[0]['lastOn']->toDateString())->toBe('2026-09-20')
        ->and($loads[1])->toMatchArray(['sessions' => 1, 'first' => 20.0, 'last' => 20.0]);
});

it('counts workouts per week, skipped ones out, and the attendance of the last 30 days', function () {
    loggedLoads($this->owner, $this->client, '2026-09-28', []);
    loggedLoads($this->owner, $this->client, '2026-09-22', []);
    loggedLoads($this->owner, $this->client, '2026-09-23', [], 'skipped');
    app(Schedule::class)->handle($this->client, Carbon::parse('2026-09-14 07:00'), 60, weeks: 2)
        ->each(fn ($appointment, $index) => $appointment->update(['status' => $index === 0 ? AppointmentStatus::Done : AppointmentStatus::Missed]));

    $frequency = app(SummarizeFrequency::class)->handle($this->client, 3);

    expect(array_column($frequency['weeks'], 'count'))->toBe([0, 1, 1])
        ->and($frequency['weeks'][0]['start']->toDateString())->toBe('2026-09-14')
        ->and($frequency)->toMatchArray(['last30' => 2, 'attended' => 1, 'missed' => 1]);
});

it('shows the progress on the client page', function () {
    loggedLoads($this->owner, $this->client, '2026-09-01', ['api:squat' => 40.0]);
    loggedLoads($this->owner, $this->client, '2026-09-20', ['api:squat' => 47.5]);

    Livewire::test('pages::clients.progress-panel', ['client' => $this->client])
        ->assertSee(['Squat', '40 kg', '47.5 kg', '+7.5 kg']);

    Livewire::test('pages::clients.progress-panel', ['client' => Client::factory()->assignedTo($this->owner)->create()])
        ->assertSee('No loads logged yet.');
});

it('opens on its tabs, with the follow-up first', function () {
    $this->get(route('clients.show', ['current_team' => $this->owner->currentTeam->slug, 'client' => $this->client->ulid]))
        ->assertOk()
        ->assertSeeInOrder(['data-test="tab-acompanhamento"', 'data-test="tab-fases"', 'data-test="tab-historico"', 'data-test="tab-evolucao"', 'data-test="tab-dados"'], false)
        ->assertDontSee('data-test="tab-agenda"', false)
        ->assertSee('What I need to know');
});
