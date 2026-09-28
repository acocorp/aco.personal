<?php

use App\Actions\Teams\CreateTeam;
use App\Data\UserTeam;
use App\Models\Team;
use App\Rules\TeamName;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Teams')] class extends Component {
    public string $name = '';

    public function createTeam(CreateTeam $createTeam): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', new TeamName],
        ]);

        $team = $createTeam->handle(Auth::user(), $validated['name']);

        $this->dispatch('close-modal', name: 'create-team');

        $this->reset('name');

        Flux::toast(variant: 'success', text: __('Team created.'));

        $this->redirectRoute('teams.edit', ['team' => $team->slug], navigate: true);
    }

    public function leaveTeam(int $teamId): void
    {
        $team = Team::findOrFail($teamId);
        $user = Auth::user();

        Gate::authorize('leave', $team);

        $fallbackTeam = $user->isCurrentTeam($team)
            ? $user->fallbackTeam($team)
            : null;

        $team->memberships()
            ->where('user_id', $user->id)
            ->delete();

        if ($fallbackTeam) {
            $user->switchTeam($fallbackTeam);
        }

        $this->dispatch('close-modal', name: "leave-team-{$teamId}");

        Flux::toast(variant: 'success', text: __('You left the team ":name"', ['name' => $team->name]));

        $this->redirectRoute('teams.index', navigate: true);
    }

    /**
     * @return Collection<int, UserTeam>
     */
    #[Computed]
    public function teams(): Collection
    {
        return Auth::user()->toUserTeams(includeCurrent: true);
    }
}; ?>

<x-pages::settings.layout :heading="__('Teams')" :subheading="__('Manage your teams and team memberships')">
    <x-kronofit.panel :padding="false" :title="__('Your teams')">
        <x-slot:actions>
            <flux:modal.trigger name="create-team">
                <flux:button variant="primary" size="sm" icon="plus" data-test="teams-new-team-button">{{ __('New team') }}</flux:button>
            </flux:modal.trigger>
        </x-slot:actions>

        @if ($this->teams->isEmpty())
            <x-kronofit.empty-state plain icon="user-group" :title="__('You don\'t belong to any teams yet.')" />
        @else
            <x-kronofit.rows flush>
                @foreach ($this->teams as $team)
                    <x-kronofit.row :href="route('teams.edit', $team->slug)" wire:key="team-{{ $team->id }}" data-test="team-row">
                        <x-slot:leading>
                            <span class="grid size-8 place-items-center rounded-md bg-selected text-xs font-semibold text-ink uppercase">{{ Str::substr($team->name, 0, 1) }}</span>
                        </x-slot:leading>
                        <span class="flex items-center gap-2">
                            {{ $team->name }}
                            @if ($team->isPersonal)
                                <x-kronofit.badge>{{ __('Personal') }}</x-kronofit.badge>
                            @endif
                            @if ($team->isCurrent)
                                <x-kronofit.badge tone="success">{{ __('Current') }}</x-kronofit.badge>
                            @endif
                        </span>
                        <x-slot:meta>{{ $team->roleLabel }}</x-slot:meta>
                        <x-slot:trailing>
                            @if (! $team->isPersonal && $team->role !== 'owner')
                                <flux:modal.trigger :name="'leave-team-'.$team->id">
                                    <x-kronofit.icon-button icon="arrow-right-start-on-rectangle" :label="__('Leave team')" data-test="team-leave-button" />
                                </flux:modal.trigger>
                            @endif
                            <x-kronofit.icon-button
                                :icon="$team->role === 'member' ? 'eye' : 'pencil'"
                                :label="$team->role === 'member' ? __('View team') : __('Edit team')"
                                :href="route('teams.edit', $team->slug)"
                                wire:navigate
                                :data-test="$team->role === 'member' ? 'team-view-button' : 'team-edit-button'"
                            />
                        </x-slot:trailing>
                    </x-kronofit.row>

                @endforeach
            </x-kronofit.rows>
        @endif
    </x-kronofit.panel>

    @foreach ($this->teams as $team)
        @if (! $team->isPersonal && $team->role !== 'owner')
            <x-kronofit.dialog :name="'leave-team-'.$team->id" size="sm" :title="__('Leave team')" :description="__('Are you sure you want to leave :name?', ['name' => $team->name])" focusable>
                <form wire:submit="leaveTeam({{ $team->id }})">
                    <x-kronofit.form-actions>
                        <flux:modal.close>
                            <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                        </flux:modal.close>
                        <flux:button variant="danger" type="submit" data-test="leave-team-confirm">{{ __('Leave team') }}</flux:button>
                    </x-kronofit.form-actions>
                </form>
            </x-kronofit.dialog>
        @endif
    @endforeach

    <x-kronofit.dialog name="create-team" :title="__('Create a new team')" :description="__('Give your team a name to get started.')" :show="$errors->isNotEmpty()" focusable>
        <form wire:submit="createTeam">
            <flux:input wire:model="name" :label="__('Team name')" type="text" required autofocus data-test="create-team-name" />

            <x-kronofit.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="create-team-submit">{{ __('Create team') }}</flux:button>
            </x-kronofit.form-actions>
        </form>
    </x-kronofit.dialog>
</x-pages::settings.layout>
