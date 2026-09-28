<?php

use App\Data\TeamPermissions;
use App\Enums\TeamRole;
use App\Models\Team;
use App\Rules\TeamName;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public Team $teamModel;

    public string $teamName = '';

    public array $teamData = [];

    public array $members = [];

    public array $invitations = [];

    public array $availableRoles = [];

    public bool $isCurrentTeam = false;

    public function mount(Team $team): void
    {
        $this->teamModel = $team;
        $this->teamName = $team->name;

        $this->populateTeamData();
    }

    public function updateTeam(): void
    {
        Gate::authorize('update', $this->teamModel);

        $validated = $this->validate([
            'teamName' => ['required', 'string', 'max:255', new TeamName],
        ]);

        $team = DB::transaction(function () use ($validated) {
            $team = Team::whereKey($this->teamModel->id)->lockForUpdate()->firstOrFail();

            $team->update(['name' => $validated['teamName']]);

            return $team;
        });

        $this->teamModel = $team;

        $this->populateTeamData();

        Flux::toast(variant: 'success', text: __('Team updated.'));

        $this->redirectRoute('teams.edit', ['team' => $this->teamModel->fresh()->slug], navigate: true);
    }

    public function updateMember(int $userId, string $role): void
    {
        Gate::authorize('updateMember', $this->teamModel);

        $validated = Validator::make(['role' => $role], [
            'role' => ['required', 'string', Rule::enum(TeamRole::class)],
        ])->validate();

        $this->teamModel->memberships()
            ->where('user_id', $userId)
            ->firstOrFail()
            ->update(['role' => TeamRole::from($validated['role'])]);

        $this->populateTeamData();

        Flux::toast(variant: 'success', text: __('Member role updated.'));
    }

    private function populateTeamData(): void
    {
        $user = Auth::user();

        $team = $this->teamModel->fresh();

        $this->teamData = [
            'id' => $team->id,
            'name' => $team->name,
            'slug' => $team->slug,
            'is_personal' => $team->is_personal,
        ];

        $this->members = $team->members()->get()->map(fn ($member) => [
            'id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'avatar' => $member->avatar ?? null,
            'initials' => $member->initials(),
            'role' => $member->pivot->role->value,
            'role_label' => $member->pivot->role->label(),
        ])->toArray();

        $this->invitations = $team->invitations()
            ->whereNull('accepted_at')
            ->get()
            ->map(fn ($invitation) => [
                'code' => $invitation->code,
                'email' => $invitation->email,
                'role' => $invitation->role->value,
                'role_label' => $invitation->role->label(),
                'created_at' => $invitation->created_at->toISOString(),
            ])->toArray();

        $this->availableRoles = TeamRole::assignable();

        $this->isCurrentTeam = $user->isCurrentTeam($team);
    }

    public function render()
    {
        $teamName = $this->teamData['name'] ?? $this->teamModel->name;

        $title = $this->permissions->canUpdateTeam
            ? __('Edit :name', ['name' => $teamName])
            : __('View :name', ['name' => $teamName]);

        return $this->view()->title($title);
    }

    #[Computed]
    public function permissions(): TeamPermissions
    {
        return Auth::user()->toTeamPermissions($this->teamModel);
    }
}; ?>

<x-pages::settings.layout :heading="$teamData['name']" :subheading="__('Manage your team settings')">
    @if ($this->permissions->canUpdateTeam)
        <x-kronofit.panel :title="__('Team name')">
            <form wire:submit="updateTeam" id="team-form">
                <flux:input wire:model="teamName" :aria-label="__('Team name')" required data-test="team-name-input" />
            </form>
            <x-slot:footer>
                <flux:button variant="primary" size="sm" type="submit" form="team-form" class="ms-auto" data-test="team-save-button">{{ __('Save') }}</flux:button>
            </x-slot:footer>
        </x-kronofit.panel>
    @endif

    <x-kronofit.panel
        :padding="false"
        :title="__('Team members')"
        :description="$this->permissions->canAddMember || $this->permissions->canUpdateMember || $this->permissions->canRemoveMember ? __('Manage who belongs to this team') : null"
    >
        @if ($this->permissions->canCreateInvitation)
            <x-slot:actions>
                <flux:modal.trigger name="invite-member">
                    <flux:button variant="primary" size="sm" icon="user-plus" data-test="invite-member-button">{{ __('Invite member') }}</flux:button>
                </flux:modal.trigger>
            </x-slot:actions>
        @endif

        <x-kronofit.rows flush>
            @foreach ($members as $member)
                <x-kronofit.row wire:key="member-{{ $member['id'] }}" data-test="member-row">
                    <x-slot:leading><flux:avatar :name="$member['name']" :initials="$member['initials']" size="sm" /></x-slot:leading>
                    {{ $member['name'] }}
                    <x-slot:meta>{{ $member['email'] }}</x-slot:meta>
                    <x-slot:trailing>
                        @if ($member['role'] !== 'owner' && $this->permissions->canUpdateMember)
                            <flux:dropdown position="bottom" align="end">
                                <flux:button size="sm" icon:trailing="chevron-down" data-test="member-role-trigger">{{ $member['role_label'] }}</flux:button>
                                <flux:menu>
                                    @foreach ($availableRoles as $role)
                                        <flux:menu.item as="button" type="button" wire:click="updateMember({{ $member['id'] }}, '{{ $role['value'] }}')" data-test="member-role-option">{{ $role['label'] }}</flux:menu.item>
                                    @endforeach
                                </flux:menu>
                            </flux:dropdown>
                        @else
                            <x-kronofit.badge size="md">{{ $member['role_label'] }}</x-kronofit.badge>
                        @endif

                        @if ($member['role'] !== 'owner' && $this->permissions->canRemoveMember)
                            <flux:modal.trigger name="remove-member-{{ $member['id'] }}">
                                <x-kronofit.icon-button icon="x-mark" :label="__('Remove member')" data-test="member-remove-button" />
                            </flux:modal.trigger>
                        @endif
                    </x-slot:trailing>
                </x-kronofit.row>
            @endforeach
        </x-kronofit.rows>
    </x-kronofit.panel>

    @foreach ($members as $member)
        @if ($member['role'] !== 'owner' && $this->permissions->canRemoveMember)
            <livewire:pages::teams.remove-member-modal
                :team="$teamModel"
                :member-id="$member['id']"
                :member-name="$member['name']"
                :modal-name="'remove-member-'.$member['id']"
                :key="'remove-member-modal-'.$member['id']"
            />
        @endif
    @endforeach

    @if (count($invitations) > 0)
        <x-kronofit.panel :padding="false" :title="__('Pending invitations')" :description="__('Invitations that have not been accepted yet')">
            <x-kronofit.rows flush>
                @foreach ($invitations as $invitation)
                    <x-kronofit.row wire:key="invitation-{{ $invitation['code'] }}" data-test="invitation-row">
                        <x-slot:leading>
                            <div class="grid size-8 place-items-center rounded-full bg-selected text-ink-subtle"><flux:icon.envelope variant="micro" class="size-4" /></div>
                        </x-slot:leading>
                        {{ $invitation['email'] }}
                        <x-slot:meta>{{ $invitation['role_label'] }}</x-slot:meta>
                        @if ($this->permissions->canCancelInvitation)
                            <x-slot:trailing>
                                <flux:modal.trigger name="cancel-invitation-{{ $invitation['code'] }}">
                                    <x-kronofit.icon-button icon="x-mark" :label="__('Cancel invitation')" data-test="invitation-cancel-button" />
                                </flux:modal.trigger>
                            </x-slot:trailing>
                        @endif
                    </x-kronofit.row>
                @endforeach
            </x-kronofit.rows>
        </x-kronofit.panel>

        @if ($this->permissions->canCancelInvitation)
            @foreach ($invitations as $invitation)
                <livewire:pages::teams.cancel-invitation-modal
                    :team="$teamModel"
                    :invitation-code="$invitation['code']"
                    :invitation-email="$invitation['email']"
                    :modal-name="'cancel-invitation-'.$invitation['code']"
                    :key="'cancel-invitation-modal-'.$invitation['code']"
                />
            @endforeach
        @endif
    @endif

    @if ($this->permissions->canDeleteTeam && ! $teamData['is_personal'])
        <x-kronofit.alert tone="danger" :title="__('Delete team')">
            {{ __('Permanently delete your team') }}. {{ __('Please proceed with caution, this cannot be undone.') }}
            <x-slot:actions>
                <flux:modal.trigger name="delete-team">
                    <flux:button variant="danger" size="sm" data-test="delete-team-button">{{ __('Delete team') }}</flux:button>
                </flux:modal.trigger>
            </x-slot:actions>
        </x-kronofit.alert>
    @endif

    @if ($this->permissions->canCreateInvitation)
        <livewire:pages::teams.invite-member-modal :team="$teamModel" />
    @endif

    @if ($this->permissions->canDeleteTeam && ! $teamData['is_personal'])
        <livewire:pages::teams.delete-team-modal :team="$teamModel" />
    @endif
</x-pages::settings.layout>
