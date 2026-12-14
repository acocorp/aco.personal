<?php

use App\Enums\ClientStatus;
use App\Enums\TeamRole;
use App\Models\Client;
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
        $client = Client::factory()->assignedTo($owner)->create();

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])
            ->set('body', 'Dor no joelho esquerdo após agachamento')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSee('Dor no joelho esquerdo após agachamento');

        $raw = DB::table('client_notes')->value('body');

        expect($raw)->not->toContain('joelho')
            ->and($client->notes()->firstOrFail()->body)->toBe('Dor no joelho esquerdo após agachamento');
    });

    it('lets the author delete their note', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();
        $note = $client->notes()->create(['author_id' => $owner->id, 'body' => 'x']);

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])->call('deleteNote', $note->id);

        expect($client->notes()->count())->toBe(0);
    });

    it('does not let a personal delete a note written by the owner', function () {
        $owner = User::factory()->create();
        $trainer = teammate($owner);
        $client = Client::factory()->assignedTo($trainer)->create();
        $note = $client->notes()->create(['author_id' => $owner->id, 'body' => 'nota do dono']);

        $this->actingAs($trainer);

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])
            ->call('deleteNote', $note->id)
            ->assertForbidden();

        expect($client->notes()->count())->toBe(1);
    });

    it('lets the owner delete any note of the team', function () {
        $owner = User::factory()->create();
        $trainer = teammate($owner);
        $client = Client::factory()->assignedTo($trainer)->create();
        $note = $client->notes()->create(['author_id' => $trainer->id, 'body' => 'x']);

        $this->actingAs($owner);

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])->call('deleteNote', $note->id);

        expect($client->notes()->count())->toBe(0);
    });

    it('forbids a colleague from adding notes', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo(teammate($owner))->create();
        $this->actingAs(teammate($owner));

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])
            ->set('body', 'intruso')
            ->call('addNote')
            ->assertForbidden();

        expect($client->notes()->count())->toBe(0);
    });
});

describe('events', function () {
    it('records restriction changes without the health note', function () {
        Http::fake(['*/api/v1/musculos' => Http::response([
            ['id' => '1', 'nome' => 'Lombar', 'slug' => 'lombar', 'grupo' => 'costas'],
        ])]);
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        $panel = Livewire::test('pages::clients.restrictions-panel', ['client' => $client])
            ->set('target', 'muscle:lombar')
            ->set('severity', 'avoid')
            ->set('note', 'Hérnia L4-L5')
            ->call('add')
            ->assertDispatched('client-history-changed');

        $panel->call('remove', $client->restrictions()->firstOrFail()->id);

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])
            ->assertSee('Restriction added: Lombar (Avoid)')
            ->assertSee('Restriction removed: Lombar');

        expect(DB::table('activity_log')->pluck('properties')->implode(' '))->not->toContain('Hérnia');
    });

    it('records status changes', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create();

        $client->update(['status' => ClientStatus::Inactive]);

        Livewire::test('pages::clients.timeline-panel', ['client' => $client])
            ->assertSee('Status changed to Inactive')
            ->assertSee('Client registered');
    });

    it('keeps the goal out of the activity log', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $client = Client::factory()->assignedTo($owner)->create(['goal' => 'Tratar diabetes']);

        $client->update(['goal' => 'Controlar hipertensão']);

        expect(DB::table('activity_log')->get()->toJson())
            ->not->toContain('diabetes')
            ->not->toContain('hipertensão');
    });
});
