<?php

use App\Enums\TeamRole;
use App\Models\Client;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function joinTeam(User $owner, TeamRole $role = TeamRole::Member): User
{
    $member = User::factory()->create();
    $team = $owner->currentTeam;

    $team->members()->attach($member, ['role' => $role->value]);
    $member->switchTeam($team);

    return $member->fresh();
}

describe('team boundary', function () {
    it('never returns clients from another team', function () {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $own = Client::factory()->assignedTo($alice)->create();
        $foreign = Client::factory()->assignedTo($bob)->create();

        $this->actingAs($alice);

        expect(Client::pluck('id')->all())->toBe([$own->id])
            ->and(Client::find($foreign->id))->toBeNull()
            ->and(Client::where('ulid', $foreign->ulid)->exists())->toBeFalse();
    });

    it('follows the current team when the user switches', function () {
        $alice = User::factory()->create();
        $personalClient = Client::factory()->assignedTo($alice)->create();

        $otherTeam = Team::factory()->create();
        $otherTeam->members()->attach($alice, ['role' => TeamRole::Member->value]);
        $alice->switchTeam($otherTeam);

        $this->actingAs($alice->fresh());

        expect(Client::find($personalClient->id))->toBeNull();
    });

    it('fails closed without an authenticated user', function () {
        Client::factory()->create();

        expect(Client::count())->toBe(0);
    });

    it('fills team_id from the current team on create', function () {
        $alice = User::factory()->create();
        $this->actingAs($alice);

        $client = Client::create(['responsible_id' => $alice->id, 'name' => 'Maria']);

        expect($client->team_id)->toBe($alice->current_team_id);
    });

    it('refuses to create a client without a team', function () {
        Client::create(['responsible_id' => User::factory()->create()->id, 'name' => 'Maria']);
    })->throws(LogicException::class);
});

describe('visibility inside a team', function () {
    it('shows a personal only their own clients', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);

        $mine = Client::factory()->assignedTo($trainer)->create();
        Client::factory()->assignedTo($owner)->create();

        $this->actingAs($trainer);

        expect(Client::visibleTo($trainer)->pluck('id')->all())->toBe([$mine->id]);
    });

    it('shows the owner every client of the team, the unassigned ones too', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);

        Client::factory()->assignedTo($trainer)->count(2)->create();
        Client::factory()->assignedTo($owner)->create();
        Client::factory()->assignedTo($owner)->create(['responsible_id' => null]);

        $this->actingAs($owner);

        expect(Client::visibleTo($owner)->count())->toBe(4);
    });

    it('shows an admin only the clients they are responsible for', function () {
        $owner = User::factory()->create();
        $admin = joinTeam($owner, TeamRole::Admin);

        $mine = Client::factory()->assignedTo($admin)->create();
        Client::factory()->assignedTo($owner)->create();
        Client::factory()->assignedTo($owner)->create(['responsible_id' => null]);

        $this->actingAs($admin);

        expect(Client::visibleTo($admin)->pluck('id')->all())->toBe([$mine->id]);
    });
});

describe('responsible in the database', function () {
    it('only accepts a member of the client\'s team', function () {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        Client::factory()->assignedTo($owner)->create(['responsible_id' => $outsider->id]);
    })->throws(QueryException::class);

    it('leaves the client without a responsible when they leave the team', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $client = Client::factory()->assignedTo($trainer)->create();

        $owner->currentTeam->memberships()->where('user_id', $trainer->id)->delete();

        expect($client->fresh()->responsible_id)->toBeNull()
            ->and($client->fresh()->team_id)->toBe($owner->current_team_id);
    });

    it('leaves the client without a responsible when their account is deleted', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $client = Client::factory()->assignedTo($trainer)->create();

        $trainer->delete();

        expect($client->fresh()->responsible_id)->toBeNull();
    });
});

describe('policy', function () {
    it('lets a personal manage their own client', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $client = Client::factory()->assignedTo($trainer)->create();

        expect($trainer->can('view', $client))->toBeTrue()
            ->and($trainer->can('update', $client))->toBeTrue();
    });

    it('blocks a personal from a colleague\'s client', function () {
        $owner = User::factory()->create();
        $trainer = joinTeam($owner);
        $colleague = joinTeam($owner);
        $client = Client::factory()->assignedTo($colleague)->create();

        expect($trainer->can('view', $client))->toBeFalse()
            ->and($trainer->can('update', $client))->toBeFalse()
            ->and($trainer->can('delete', $client))->toBeFalse();
    });

    it('lets the owner access any client of the team', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo(joinTeam($owner))->create();

        expect($owner->can('update', $client))->toBeTrue();
    });

    it('blocks the owner of another team', function () {
        $client = Client::factory()->create();
        $stranger = User::factory()->create();

        expect($stranger->can('view', $client))->toBeFalse();
    });
});
