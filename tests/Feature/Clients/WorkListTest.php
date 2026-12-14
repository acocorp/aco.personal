<?php

use App\Actions\Appointments\Schedule;
use App\Actions\Programs\Create;
use App\Actions\Sessions\Record;
use App\Enums\TeamRole;
use App\Models\Client;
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

function listPhase(Client $client, string $startsOn, int $days = 30): void
{
    app(Create::class)->handle($client, ['name' => 'Fase '.$client->name, 'startsOn' => $startsOn, 'validity' => 'days', 'days' => $days]);
}

it('shows where each client stands: phase, last workout and next session', function () {
    $maria = Client::factory()->assignedTo($this->owner)->create(['name' => 'Maria']);
    listPhase($maria, '2026-09-20', 60);
    app(Record::class)->handle($this->owner, $maria, null, ['performedOn' => '2026-09-26', 'status' => 'done', 'items' => []]);
    app(Schedule::class)->handle($maria, Carbon::parse('2026-09-29 07:00'), 60);

    Livewire::test('pages::clients.index')
        ->assertSee(['Fase Maria', 'Ongoing', '26/09', 'Tomorrow', '07:00']);
});

it('narrows to the clients that need attention, the lists the dashboard counts', function () {
    listPhase($renew = Client::factory()->assignedTo($this->owner)->create(['name' => 'Renova']), '2026-09-01');
    Client::factory()->assignedTo($this->owner)->create(['name' => 'Sem Fase']);
    listPhase($absent = Client::factory()->assignedTo($this->owner)->create(['name' => 'Sumido']), '2026-09-15', 60);
    app(Record::class)->handle($this->owner, $absent, null, ['performedOn' => '2026-09-01', 'status' => 'done', 'items' => []]);

    $page = Livewire::test('pages::clients.index');

    expect($page->instance()->attentionCounts)->toBe(['renovar' => 1, 'sem-fase' => 1, 'ausentes' => 1, 'sem-responsavel' => 0]);

    $page->set('attention', ['renovar'])->assertSee('Renova')->assertDontSee('Sumido')
        ->set('attention', ['sem-fase'])->assertSee('Sem Fase')->assertDontSee('Renova')
        ->set('attention', ['ausentes'])->assertSee('Sumido')->assertDontSee('Sem Fase')
        ->set('attention', ['renovar', 'ausentes'])->assertSee(['Renova', 'Sumido'])->assertDontSee('Sem Fase')
        ->call('dropAttention', 'renovar')->assertSet('attention', ['ausentes'])->assertDontSee('Renova')
        ->set('attention', ['nope'])->assertSee(['Renova', 'Sem Fase', 'Sumido'])
        ->call('clearFilters')->assertSet('attention', []);
});

it('opens already narrowed from the dashboard links', function () {
    listPhase(Client::factory()->assignedTo($this->owner)->create(['name' => 'Renova']), '2026-09-01');
    Client::factory()->assignedTo($this->owner)->create(['name' => 'Sem Fase']);

    Livewire::withQueryParams(['atencao' => ['renovar']])
        ->test('pages::clients.index')
        ->assertSet('attention', ['renovar'])
        ->assertSee('Renova')
        ->assertDontSee('Sem Fase');

    Livewire::withQueryParams(['atencao' => 'renovar'])
        ->test('pages::clients.index')
        ->assertSee('Renova');
});

it('filters by personal for owners in a team of several personals', function () {
    $trainer = User::factory()->create(['name' => 'Colega']);
    $this->owner->currentTeam->members()->attach($trainer, ['role' => TeamRole::Member->value]);
    $trainer->switchTeam($this->owner->currentTeam);
    Client::factory()->assignedTo($trainer->fresh())->create(['name' => 'Aluna da Colega']);
    Client::factory()->assignedTo($this->owner)->create(['name' => 'Aluno do Dono']);

    Livewire::test('pages::clients.index')
        ->assertSee(['Aluna da Colega', 'Aluno do Dono', 'All trainers'])
        ->set('responsibleFilter', $trainer->id)
        ->assertSee('Aluna da Colega')
        ->assertDontSee('Aluno do Dono');
});

it('builds the WhatsApp link from a Brazilian phone', function (?string $phone, ?string $url) {
    expect((new Client(['phone' => $phone]))->whatsappUrl())->toBe($url);
})->with([
    'with DDD' => ['(11) 98765-4321', 'https://wa.me/5511987654321'],
    'with country code' => ['+55 11 98765-4321', 'https://wa.me/5511987654321'],
    'too short' => ['9876-4321', null],
    'none' => [null, null],
]);
