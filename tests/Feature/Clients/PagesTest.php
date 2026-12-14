<?php

use App\Actions\Programs\Create;
use App\Enums\ClientStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\ProfileTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function member(User $owner, TeamRole $role = TeamRole::Member): User
{
    $member = User::factory()->create();
    $owner->currentTeam->members()->attach($member, ['role' => $role->value]);
    $member->switchTeam($owner->currentTeam);

    return $member->fresh();
}

function clientUrl(string $name, Client $client): string
{
    return route($name, ['current_team' => $client->team->slug, 'client' => $client->ulid]);
}

describe('listing', function () {
    it('shows a personal only their own clients', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        Client::factory()->assignedTo($trainer)->create(['name' => 'Ana Mine']);
        Client::factory()->assignedTo($owner)->create(['name' => 'Bruno Owner']);

        $this->actingAs($trainer);

        Livewire::test('pages::clients.index')
            ->assertSee('Ana Mine')
            ->assertDontSee('Bruno Owner');
    });

    it('shows the owner every client of the team', function () {
        $owner = User::factory()->create();
        Client::factory()->assignedTo(member($owner))->create(['name' => 'Ana Colleague']);

        $this->actingAs($owner);

        Livewire::test('pages::clients.index')->assertSee('Ana Colleague');
    });

    it('filters by name and status', function () {
        $owner = User::factory()->create();
        Client::factory()->assignedTo($owner)->create(['name' => 'Carla Ativa']);
        Client::factory()->assignedTo($owner)->create(['name' => 'Diego Inativo', 'status' => ClientStatus::Inactive]);

        $this->actingAs($owner);

        Livewire::test('pages::clients.index')
            ->assertSee('Carla Ativa')
            ->assertDontSee('Diego Inativo')
            ->set('status', 'inactive')
            ->assertSee('Diego Inativo')
            ->set('status', 'all')
            ->set('search', 'carla')
            ->assertSee('Carla Ativa')
            ->assertDontSee('Diego Inativo');
    });

    it('shows each applied filter inside the search and leaves the default status out', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::clients.index')
            ->assertDontSeeHtml('aria-label="Remove Active"')
            ->set('status', 'inactive')
            ->set('attention', ['sem-fase'])
            ->assertSeeHtml('aria-label="Remove Inactive clients"')
            ->assertSeeHtml('aria-label="Remove No phase"')
            ->call('clearFilters')
            ->assertDontSeeHtml('aria-label="Remove Inactive clients"')
            ->assertDontSeeHtml('aria-label="Remove No phase"');
    });
});

describe('creating', function () {
    it('goes in steps: who they are, then the context, checking each before the next', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::clients.create')
            ->assertSet('step', 'who')
            ->assertSee('Step 1 of 3')
            ->assertSeeHtml('data-test="step-cancel"')
            ->assertDontSeeHtml('data-test="goal-picker"')
            ->call('next')
            ->assertHasErrors(['form.name' => 'required', 'form.phone' => 'required_without'])
            ->assertSet('step', 'who')
            ->set('form.name', 'Maria Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->call('next')
            ->assertHasNoErrors()
            ->assertSet('step', 'context')
            ->assertSee('Step 2 of 3')
            ->assertSeeHtml('data-test="goal-picker"')
            ->call('back')
            ->assertSet('step', 'who')
            ->assertSet('form.name', 'Maria Souza');

        expect(Client::count())->toBe(0);
    });

    it('ends with the client\'s link, ready to send on WhatsApp or by e-mail', function () {
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->set('form.email', 'maria@example.com')
            ->call('next')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Step 3 of 3')
            ->assertSee('Maria Souza added')
            ->assertSeeHtml('data-test="client-access-url"')
            ->assertSeeHtml('href="https://wa.me/5511999999999?text=')
            ->assertSeeHtml('href="mailto:maria@example.com?subject=')
            ->assertSeeHtml('data-test="client-open"');

        $client = Client::firstOrFail();
        $path = explode('/', (string) parse_url((string) $page->get('link'), PHP_URL_PATH));
        expect($path[3])->toBe($client->ulid);

        Auth::logout();
        Livewire::test('pages::client.access', ['client' => $path[3], 'token' => $path[4]])
            ->assertSee('Hi, Maria!')
            ->assertSet('form.email', 'maria@example.com');
    });

    it('goes back to the step with the problem when adding fails', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria Souza')
            ->set('form.phone', '(11) 99999-9999')
            ->call('next')
            ->set('form.name', '')
            ->call('save')
            ->assertHasErrors(['form.name'])
            ->assertSet('step', 'who');
    });

    it('creates a client with the basics, the consent confirmed by adding them', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::clients.create')
            ->set('form.name', '  Maria   Souza ')
            ->set('form.birthDate', '1990-05-10')
            ->set('form.phone', '(11) 99999-9999')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml('data-test="client-created"');

        $client = Client::firstOrFail();

        expect($client->name)->toBe('Maria Souza')
            ->and($client->responsible_id)->toBe($owner->id)
            ->and($client->consent_at)->not->toBeNull()
            ->and($client->profile_template_id)->toBeNull()
            ->and($client->birth_date->toDateString())->toBe('1990-05-10');
    });

    it('applies the starting profile and copies its tags', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $template = ProfileTemplate::where('name', 'Sedentário')->firstOrFail();

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('templateId', (string) $template->id)
            ->call('save')
            ->assertHasNoErrors();

        $client = Client::firstOrFail();

        expect($client->profile_template_id)->toBe($template->id)
            ->and($client->tags()->pluck('name')->all())->toEqualCanonicalizing($template->tags);
    });

    it('rejects a profile from another team', function () {
        $other = User::factory()->create();
        $foreign = ProfileTemplate::withoutGlobalScopes()->where('team_id', $other->current_team_id)->firstOrFail();
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('templateId', (string) $foreign->id)
            ->call('save')
            ->assertHasErrors(['templateId']);

        expect(Client::count())->toBe(0);
    });

    it('offers the team profiles to choose from', function () {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->call('next')
            ->assertSee('Sedentário')
            ->assertSee('Reabilitação');
    });

    it('accepts phones with the area code, with or without a mask', function (string $phone) {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', $phone)
            ->call('save')
            ->assertHasNoErrors();
    })->with(['(11) 99999-9999', '(11) 3333-4444', '11999999999', '+55 11 99999-9999', '+1 415 555 2671']);

    it('needs a phone or an e-mail, and keeps the e-mail in lower case', function () {
        $this->actingAs(User::factory()->create());

        $page = Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->call('save')
            ->assertHasErrors(['form.phone' => 'required_without'])
            ->assertHasNoErrors(['form.email'])
            ->assertSeeHtml('data-test="client-contact"');

        expect(substr_count($page->html(), 'Add a phone or an e-mail.'))->toBe(1);

        $page->set('form.email', 'Maria@Example.com')
            ->set('form.whatsapp', false)
            ->call('save')
            ->assertHasNoErrors();

        expect(Client::firstOrFail())
            ->email->toBe('maria@example.com')
            ->phone->toBeNull()
            ->whatsapp->toBeFalse();
    });

    it('rejects phones without the area code or with letters', function (string $phone) {
        $this->actingAs(User::factory()->create());

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', $phone)
            ->call('save')
            ->assertHasErrors(['form.phone']);
    })->with(['99999-9999', 'ligar depois', '(11) 99999-9999 r. 22']);

    it('asks for the personal only in a team with other personals', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::clients.create')->assertDontSeeHtml('data-test="client-responsible"');

        member($owner);

        Livewire::test('pages::clients.create')->assertSeeHtml('data-test="client-responsible"');
    });

    it('ignores a personal trying to assign the client to someone else', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $this->actingAs($trainer);

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', $owner->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(Client::firstOrFail()->responsible_id)->toBe($trainer->id);
    });

    it('lets the owner assign a client to a team member', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $this->actingAs($owner);

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', $trainer->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(Client::firstOrFail()->responsible_id)->toBe($trainer->id);
    });

    it('rejects assigning a client to someone outside the team', function () {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $this->actingAs($owner);

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('responsibleId', $outsider->id)
            ->call('save')
            ->assertHasErrors(['responsibleId']);
    });

    it('lets the owner add a client without a responsible', function () {
        $owner = User::factory()->create();
        member($owner);
        $this->actingAs($owner);

        Livewire::test('pages::clients.create')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', null)
            ->call('save')
            ->assertHasNoErrors();

        expect(Client::firstOrFail()->responsible_id)->toBeNull();
    });

    it('keeps an admin as the responsible of the clients they add', function () {
        $owner = User::factory()->create();
        $admin = member($owner, TeamRole::Admin);
        $this->actingAs($admin);

        Livewire::test('pages::clients.create')
            ->assertDontSeeHtml('data-test="client-responsible"')
            ->set('form.name', 'Maria')
            ->set('form.phone', '(11) 99999-9999')
            ->set('responsibleId', $owner->id)
            ->call('save')
            ->assertHasNoErrors();

        expect(Client::firstOrFail()->responsible_id)->toBe($admin->id);
    });

    it('goes back to where the personal came from on cancel', function () {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $dashboard = route('dashboard', ['current_team' => $owner->currentTeam->slug]);

        Livewire::withHeaders(['Referer' => $dashboard])->test('pages::clients.create')->assertSet('backUrl', $dashboard);
        Livewire::withHeaders(['Referer' => 'https://elsewhere.test/page'])->test('pages::clients.create')
            ->assertSet('backUrl', route('clients.index', ['current_team' => $owner->currentTeam->slug]));
    });
});

describe('viewing and editing', function () {
    it('returns 404 for a client of another team', function () {
        $client = Client::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get(route('clients.show', ['current_team' => User::latest('id')->first()->currentTeam->slug, 'client' => $client->ulid]))
            ->assertNotFound();
    });

    it('forbids a personal from opening a colleague\'s client', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $client = Client::factory()->assignedTo(member($owner))->create();

        $this->actingAs($trainer)->get(clientUrl('clients.show', $client))->assertForbidden();
        $this->actingAs($trainer)->get(clientUrl('clients.edit', $client))->assertForbidden();
    });

    it('shows the client to their personal', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo($owner)->create(['name' => 'Maria', 'goal' => 'Correr 10km']);

        $this->actingAs($owner)->get(clientUrl('clients.show', $client))
            ->assertOk()
            ->assertSee('Maria')
            ->assertSee('Correr 10km');
    });

    it('keeps the personal when a personal edits their client', function () {
        $owner = User::factory()->create();
        $trainer = member($owner);
        $client = Client::factory()->assignedTo($trainer)->create();
        $this->actingAs($trainer);

        Livewire::test('pages::clients.edit', ['client' => $client])
            ->set('form.name', 'Novo Nome')
            ->set('responsibleId', $owner->id)
            ->set('status', 'inactive')
            ->call('save')
            ->assertHasNoErrors();

        $client->refresh();

        expect($client->name)->toBe('Novo Nome')
            ->and($client->status)->toBe(ClientStatus::Inactive)
            ->and($client->responsible_id)->toBe($trainer->id);
    });

    it('soft deletes a client', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo($owner)->create();
        $this->actingAs($owner);

        Livewire::test('pages::clients.edit', ['client' => $client])->call('delete');

        expect(Client::count())->toBe(0)
            ->and(Client::withTrashed()->count())->toBe(1);
    });
});

describe('first steps', function () {
    it('guides the personal after signing up a client', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo($owner)->create(['consent_at' => null]);

        $this->actingAs($owner)->get(clientUrl('clients.show', $client))
            ->assertOk()
            ->assertSee('First steps')
            ->assertSeeHtml('data-test="first-step-phase"')
            ->assertSee(route('programs.create', ['current_team' => $owner->currentTeam->slug, 'client' => $client->ulid]), false)
            ->assertSee("\$dispatch('new-appointment', { client: '{$client->ulid}' })");
    });

    it('schedules the first session without leaving the page', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo($owner)->create(['consent_at' => null]);
        $this->actingAs($owner);

        $this->get(clientUrl('clients.show', $client))->assertSeeLivewire('schedule-appointment');

        $followUp = Livewire::test('pages::clients.follow-up', ['client' => $client])
            ->assertSeeHtml('data-test="first-step-session"');

        Livewire::test('schedule-appointment')
            ->call('start', now()->addDay()->toDateString(), '18:00', $client->ulid)
            ->call('schedule')
            ->assertHasNoErrors()
            ->assertDispatched('appointments-scheduled');

        $followUp->dispatch('appointments-scheduled', date: now()->addDay()->toDateString(), client: $client->ulid)
            ->assertDontSeeHtml('data-test="first-step-session"');
    });

    it('leaves once the phase and the first session are in, consent or not', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo($owner)->create(['consent_at' => null]);
        $this->actingAs($owner);
        app(Create::class)->handle($client, ['name' => 'Adaptação', 'startsOn' => now()->toDateString(), 'validity' => 'days', 'days' => 30]);
        Appointment::factory()->create(['client_id' => $client->id]);

        $this->get(clientUrl('clients.show', $client))->assertOk()->assertDontSee('First steps');
    });

    it('is not shown for clients signed up long ago', function () {
        $owner = User::factory()->create();
        $client = Client::factory()->assignedTo($owner)->create(['created_at' => now()->subDays(40)]);

        $this->actingAs($owner)->get(clientUrl('clients.show', $client))->assertOk()->assertDontSee('First steps');
    });
});
