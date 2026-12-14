<?php

use App\Actions\Teams\RemoveMember;
use App\Data\TeamPermissions;
use App\Enums\AppointmentStatus;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Livewire\Concerns\InteractsWithTrainers;
use App\Models\Appointment;
use App\Models\Student;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Rules\TeamName;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    use InteractsWithTrainers;

    #[Locked]
    public Team $team;

    public string $name = '';

    #[Locked]
    public ?int $memberId = null;

    public ?int $heirId = null;

    public function mount(): void
    {
        $this->team = Auth::user()->currentTeam;
        $this->name = $this->team->name;
    }

    public function render()
    {
        return $this->view()->title($this->team->name);
    }

    public function rename(): void
    {
        Gate::authorize('update', $this->team);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', new TeamName],
        ]);

        $this->team->update(['name' => $validated['name']]);

        Flux::toast(variant: 'success', text: __('Team updated.'));

        $this->redirectRoute('teams.show', ['current_team' => $this->team->slug], navigate: true);
    }

    public function open(int $userId): void
    {
        $this->memberId = $userId;
        unset($this->member, $this->students, $this->holds);
        abort_if($this->member === null, 404);

        Flux::modal('member')->show();
    }

    public function updateMember(int $userId, string $role): void
    {
        Gate::authorize('updateMember', $this->team);

        $validated = Validator::make(['role' => $role], [
            'role' => ['required', 'string', Rule::enum(TeamRole::class)->except(TeamRole::Owner)],
        ])->validate();

        $this->team->memberships()
            ->where('user_id', $userId)
            ->where('role', '!=', TeamRole::Owner)
            ->firstOrFail()
            ->update(['role' => TeamRole::from($validated['role'])]);

        unset($this->members, $this->member);

        Flux::toast(variant: 'success', text: __('Member role updated.'));
    }

    public function confirmRemoval(): void
    {
        Gate::authorize('removeMember', $this->team);

        $this->heirId = null;
        $this->resetErrorBag();

        Flux::modal('member')->close();
        Flux::modal('remove-member')->show();
    }

    public function remove(RemoveMember $remove): void
    {
        Gate::authorize('removeMember', $this->team);

        $member = $this->member;
        abort_if($member === null || $member->pivot->role === TeamRole::Owner, 404);

        $validated = $this->validate([
            'heirId' => ['nullable', 'integer', Rule::in($this->heirs->pluck('id'))],
        ]);

        $heir = $validated['heirId'] === null ? null : $this->heirs->firstWhere('id', $validated['heirId']);

        $remove->handle($this->team, $member, $heir);

        $this->reset('memberId', 'heirId');
        unset($this->members, $this->member, $this->workload, $this->unassigned);

        Flux::modal('remove-member')->close();
        Flux::toast(variant: 'success', text: __('Member removed.'));
    }

    #[Computed]
    public function permissions(): TeamPermissions
    {
        return Auth::user()->toTeamPermissions($this->team);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->team->members()->orderBy('name')->get();
    }

    #[Computed]
    public function member(): ?User
    {
        return $this->members->firstWhere('id', $this->memberId);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function heirs(): Collection
    {
        return $this->members->reject(fn (User $member) => $member->id === $this->memberId)->values();
    }

    #[Computed]
    public function holds(): bool
    {
        return $this->member !== null && app(RemoveMember::class)->holds($this->team, $this->member);
    }

    /**
     * @return array<int, array{students: int, sessions: int, tasks: int}>
     */
    #[Computed]
    public function workload(): array
    {
        if (! $this->managesStudents) {
            return [];
        }

        $tally = fn (Builder $query, string $column) => $query
            ->selectRaw("{$column}, count(*) as total")
            ->groupBy($column)
            ->pluck('total', $column);

        $students = $tally(Student::query()->where('status', StudentStatus::Active), 'responsible_id');
        $sessions = $tally(Appointment::query()
            ->where('status', '!=', AppointmentStatus::Canceled)
            ->whereBetween('starts_at', [now()->startOfWeek(CarbonInterface::MONDAY), now()->endOfWeek(CarbonInterface::SUNDAY)]), 'trainer_id');
        $tasks = $tally(Task::query()->open()->whereNotNull('assignee_id'), 'assignee_id');

        return $this->members->mapWithKeys(fn (User $member) => [$member->id => [
            'students' => (int) ($students[$member->id] ?? 0),
            'sessions' => (int) ($sessions[$member->id] ?? 0),
            'tasks' => (int) ($tasks[$member->id] ?? 0),
        ]])->all();
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function students(): Collection
    {
        if ($this->memberId === null || ! $this->managesStudents) {
            return collect();
        }

        return Student::query()
            ->where('responsible_id', $this->memberId)
            ->where('status', StudentStatus::Active)
            ->orderBy('name')
            ->get(['id', 'ulid', 'name']);
    }

    #[Computed]
    public function unassigned(): int
    {
        return $this->managesStudents ? Student::query()->unassigned()->where('status', StudentStatus::Active)->count() : 0;
    }

    /**
     * @return Collection<int, TeamInvitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        return $this->team->invitations()->whereNull('accepted_at')->latest()->get();
    }
}; ?>

@php
    $permissions = $this->permissions;
    $workload = $this->workload;
@endphp

<x-aco.page width="wide" :title="$team->name">
    @if ($team->is_personal)
        <x-slot:badges><x-aco.badge>{{ __('Personal') }}</x-aco.badge></x-slot:badges>
    @endif

    <x-slot:meta>
        <x-aco.meta :items="[
            trans_choice(':count member|:count members', $this->members->count()),
            $workload ? trans_choice(':count student|:count students', array_sum(array_column($workload, 'students'))) : null,
        ]" />
    </x-slot:meta>

    @if ($permissions->canUpdateTeam || $permissions->canCreateInvitation)
        <x-slot:actions>
            @if ($permissions->canUpdateTeam)
                <flux:modal.trigger name="rename-team">
                    <flux:button size="sm" icon="pencil" data-test="team-rename-button">{{ __('Rename') }}</flux:button>
                </flux:modal.trigger>
            @endif
            @if ($permissions->canCreateInvitation)
                <flux:modal.trigger name="invite-member">
                    <flux:button variant="primary" size="sm" icon="user-plus" data-test="invite-member-button">{{ __('Invite member') }}</flux:button>
                </flux:modal.trigger>
            @endif
        </x-slot:actions>
    @endif

    <div class="space-y-8">
        @if ($this->unassigned > 0)
            <x-aco.alert tone="warning" :title="trans_choice(':count student without a responsible|:count students without a responsible', $this->unassigned)" data-test="team-unassigned">
                {{ __('Only you see them until someone is responsible for them.') }}
                <x-slot:actions>
                    <flux:button size="sm" :href="route('students.index', ['atencao' => 'sem-responsavel'])" wire:navigate>{{ __('Assign') }}</flux:button>
                </x-slot:actions>
            </x-aco.alert>
        @endif

        <x-aco.section :title="__('Members')" :count="$this->members->count()">
            <x-aco.rows>
                @foreach ($this->members as $member)
                    @php($load = $workload[$member->id] ?? null)
                    <x-aco.row :action="'open('.$member->id.')'" wire:key="member-{{ $member->id }}" data-test="member-row">
                        <x-slot:leading><flux:avatar :name="$member->name" :initials="$member->initials()" :src="$member->avatarUrl()" size="sm" circle /></x-slot:leading>
                        {{ $member->name }}
                        <x-slot:meta>
                            <x-aco.meta :items="[
                                $member->cref ? 'CREF '.$member->cref : null,
                                $load ? trans_choice(':count student|:count students', $load['students']) : null,
                                $load ? trans_choice(':count session this week|:count sessions this week', $load['sessions']) : null,
                                $load ? trans_choice(':count open task|:count open tasks', $load['tasks']) : null,
                            ]" />
                        </x-slot:meta>
                        <x-slot:trailing>
                            <x-aco.badge size="md">{{ $member->pivot->role->label() }}</x-aco.badge>
                        </x-slot:trailing>
                    </x-aco.row>
                @endforeach
            </x-aco.rows>
        </x-aco.section>

        @if ($this->invitations->isNotEmpty())
            <x-aco.section :title="__('Pending invitations')" :count="$this->invitations->count()">
                <x-aco.rows>
                    @foreach ($this->invitations as $invitation)
                        <x-aco.row wire:key="invitation-{{ $invitation->code }}" data-test="invitation-row">
                            <x-slot:leading>
                                <div class="grid size-8 place-items-center rounded-full bg-selected text-ink-subtle"><flux:icon.envelope variant="micro" class="size-4" /></div>
                            </x-slot:leading>
                            {{ $invitation->email }}
                            <x-slot:meta>{{ $invitation->role->label() }}</x-slot:meta>
                            @if ($permissions->canCancelInvitation)
                                <x-slot:trailing>
                                    <flux:modal.trigger name="cancel-invitation-{{ $invitation->code }}">
                                        <x-aco.icon-button icon="x-mark" :label="__('Cancel invitation')" data-test="invitation-cancel-button" />
                                    </flux:modal.trigger>
                                </x-slot:trailing>
                            @endif
                        </x-aco.row>
                    @endforeach
                </x-aco.rows>
            </x-aco.section>

            @if ($permissions->canCancelInvitation)
                @foreach ($this->invitations as $invitation)
                    <livewire:pages::teams.cancel-invitation-modal
                        :team="$team"
                        :invitation-code="$invitation->code"
                        :invitation-email="$invitation->email"
                        :modal-name="'cancel-invitation-'.$invitation->code"
                        :key="'cancel-invitation-modal-'.$invitation->code"
                    />
                @endforeach
            @endif
        @endif

        @if ($permissions->canDeleteTeam && ! $team->is_personal)
            <x-aco.alert tone="danger" :title="__('Delete team')">
                {{ __('Permanently delete your team') }}. {{ __('Please proceed with caution, this cannot be undone.') }}
                <x-slot:actions>
                    <flux:modal.trigger name="delete-team">
                        <flux:button variant="danger" size="sm" data-test="delete-team-button">{{ __('Delete team') }}</flux:button>
                    </flux:modal.trigger>
                </x-slot:actions>
            </x-aco.alert>
        @endif
    </div>

    <x-aco.drawer name="member">
        @if ($member = $this->member)
            @php($load = $workload[$member->id] ?? null)
            <x-slot:heading>
                <div class="flex min-w-0 items-center gap-3">
                    <flux:avatar :name="$member->name" :initials="$member->initials()" :src="$member->avatarUrl()" size="lg" circle />
                    <div class="min-w-0">
                        <h2 class="headline truncate text-2xl leading-7 text-ink" data-test="member-name">{{ $member->name }}</h2>
                        <p class="mt-0.5 text-sm text-ink-muted">
                            <x-aco.meta :items="[
                                $member->pivot->role->label(),
                                $member->pivot->created_at ? __('In the team since :date', ['date' => $member->pivot->created_at->translatedFormat('F \d\e Y')]) : null,
                            ]" />
                        </p>
                    </div>
                </div>
            </x-slot:heading>

            <div class="space-y-6">
                @if ($load)
                    <div class="card grid grid-cols-3 divide-x divide-line overflow-hidden" data-test="member-workload">
                        <x-aco.stat :label="__('Students')" :value="$load['students']" :hint="__('active')" :href="route('students.index', ['responsavel' => $member->id])" />
                        <x-aco.stat :label="__('Sessions')" :value="$load['sessions']" :hint="__('this week')" :href="route('agenda.index', ['trainer' => $member->id])" />
                        <x-aco.stat :label="__('Tasks')" :value="$load['tasks']" :hint="__('open')" :href="route('tasks.index', ['responsavel' => $member->id])" />
                    </div>
                @endif

                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div class="min-w-0">
                        <dt class="eyebrow">{{ __('Email') }}</dt>
                        <dd class="mt-1 truncate"><a href="mailto:{{ $member->email }}" class="text-ink hover:underline focus-ring">{{ $member->email }}</a></dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="eyebrow">{{ __('Phone') }}</dt>
                        <dd class="mt-1 truncate text-ink">
                            @if ($url = $member->whatsappUrl())
                                <a href="{{ $url }}" target="_blank" rel="noopener" class="hover:underline focus-ring" data-test="member-whatsapp">{{ $member->phone }}</a>
                            @else
                                {{ $member->phone ?? '—' }}
                            @endif
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="eyebrow">CREF</dt>
                        <dd class="mt-1 truncate text-ink">{{ $member->cref ?? '—' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="eyebrow">{{ __('Role') }}</dt>
                        <dd class="mt-1 text-ink">
                            @if ($permissions->canUpdateMember && $member->pivot->role !== App\Enums\TeamRole::Owner)
                                <flux:dropdown position="bottom" align="start">
                                    <flux:button size="sm" icon:trailing="chevron-down" data-test="member-role-trigger">{{ $member->pivot->role->label() }}</flux:button>
                                    <flux:menu>
                                        @foreach (App\Enums\TeamRole::assignable() as $role)
                                            <flux:menu.item as="button" type="button" wire:click="updateMember({{ $member->id }}, '{{ $role['value'] }}')" data-test="member-role-option">{{ $role['label'] }}</flux:menu.item>
                                        @endforeach
                                    </flux:menu>
                                </flux:dropdown>
                            @else
                                {{ $member->pivot->role->label() }}
                            @endif
                        </dd>
                    </div>
                </dl>

                @if ($this->managesStudents)
                    <x-aco.section :title="__('Students')" :count="$this->students->count()">
                        @if ($this->students->isEmpty())
                            <x-aco.empty-state plain icon="users" :title="__('No active students.')" class="card py-6" />
                        @else
                            <x-aco.rows data-test="member-students">
                                @foreach ($this->students as $student)
                                    <x-aco.row dense :href="route('students.show', $student)" wire:key="member-student-{{ $student->ulid }}">
                                        <x-slot:leading><flux:avatar :name="$student->name" size="xs" circle /></x-slot:leading>
                                        {{ $student->name }}
                                    </x-aco.row>
                                @endforeach
                            </x-aco.rows>
                        @endif
                    </x-aco.section>
                @endif
            </div>

            @if ($permissions->canRemoveMember && $member->pivot->role !== App\Enums\TeamRole::Owner)
                <x-slot:footer>
                    <flux:button size="sm" variant="ghost" icon="user-minus" wire:click="confirmRemoval" data-test="member-remove-button">{{ __('Remove member') }}</flux:button>
                </x-slot:footer>
            @endif
        @endif
    </x-aco.drawer>

    @if ($permissions->canRemoveMember)
        <x-aco.dialog
            name="remove-member"
            size="sm"
            :title="__('Remove team member')"
            :description="$this->member ? __('Are you sure you want to remove :name from this team?', ['name' => $this->member->name]) : null"
            focusable
        >
            <form wire:submit="remove" class="space-y-5">
                @if ($this->holds)
                    <flux:select
                        wire:model="heirId"
                        :label="__('Hand over to')"
                        :description="__('Without someone, their students are left without a responsible, and their upcoming sessions and open tasks go to the owner.')"
                        data-test="member-heir"
                    >
                        <flux:select.option value="">{{ __('No one') }}</flux:select.option>
                        @foreach ($this->heirs as $heir)
                            <flux:select.option :value="$heir->id">{{ $heir->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif

                <x-aco.form-actions>
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" type="submit" data-test="remove-member-confirm">{{ __('Remove member') }}</flux:button>
                </x-aco.form-actions>
            </form>
        </x-aco.dialog>
    @endif

    @if ($permissions->canUpdateTeam)
        <x-aco.dialog name="rename-team" size="sm" :title="__('Rename team')" focusable>
            <form wire:submit="rename" class="space-y-5">
                <flux:input wire:model="name" :label="__('Team name')" required data-test="team-name-input" />

                <x-aco.form-actions>
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit" data-test="team-save-button">{{ __('Save') }}</flux:button>
                </x-aco.form-actions>
            </form>
        </x-aco.dialog>
    @endif

    @if ($permissions->canCreateInvitation)
        <livewire:pages::teams.invite-member-modal :team="$team" />
    @endif

    @if ($permissions->canDeleteTeam && ! $team->is_personal)
        <livewire:pages::teams.delete-team-modal :team="$team" />
    @endif
</x-aco.page>
