<?php

use App\Actions\Tasks\ReconcileTaskRules;
use App\Enums\TaskAssignTo;
use App\Enums\TaskPriority;
use App\Livewire\Concerns\InteractsWithTeamPersonals;
use App\Models\TaskRule;
use App\Tasks\Triggers\Triggers;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The team's automations: what opens a task on its own (a phase ending, a student
 * absent), the task it opens, for whom and due when. Everyone sees them; owners and
 * admins switch them on and off, edit, add and delete them, and can run them now.
 */
new class extends Component {
    use InteractsWithTeamPersonals;

    public ?string $editingUlid = null;

    public string $trigger = 'phase_ending';

    /** @var array<string, int> */
    public array $params = [];

    public string $title = '';

    public string $description = '';

    public int $priority = 2;

    public string $assignTo = 'personal';

    public string $assigneeId = '';

    public bool $hasDue = true;

    public int $dueInDays = 3;

    public bool $enabled = true;

    public function mount(): void
    {
        Gate::authorize('viewAny', TaskRule::class);
    }

    /**
     * @return Collection<int, TaskRule>
     */
    #[Computed]
    public function rules(): Collection
    {
        return TaskRule::query()
            ->with('assignee:id,name')
            ->withCount(['tasks as open_tasks_count' => fn ($query) => $query->open()])
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function canManage(): bool
    {
        return Gate::allows('create', TaskRule::class);
    }

    public function create(): void
    {
        Gate::authorize('create', TaskRule::class);

        $this->editingUlid = null;
        $this->reset('trigger', 'priority', 'assignTo', 'assigneeId', 'hasDue', 'dueInDays', 'enabled');
        $this->useTriggerDefaults();
        $this->resetValidation();

        Flux::modal('rule-form')->show();
    }

    public function edit(string $ulid): void
    {
        $rule = TaskRule::query()->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $rule);

        $this->editingUlid = $rule->ulid;
        $this->trigger = $rule->trigger;
        $this->params = $rule->trigger()?->normalize($rule->params ?? []) ?? [];
        $this->title = $rule->title;
        $this->description = $rule->description;
        $this->priority = $rule->priority->value;
        $this->assignTo = $rule->assign_to->value;
        $this->assigneeId = (string) ($rule->assignee_id ?? '');
        $this->hasDue = $rule->due_in_days !== null;
        $this->dueInDays = $rule->due_in_days ?? 3;
        $this->enabled = $rule->enabled;
        $this->resetValidation();

        Flux::modal('rule-form')->show();
    }

    /**
     * A new rule starts from its trigger's suggested task.
     */
    public function updatedTrigger(): void
    {
        if ($this->editingUlid === null) {
            $this->useTriggerDefaults();
        }
    }

    public function save(): void
    {
        $rule = $this->editingUlid ? TaskRule::query()->where('ulid', $this->editingUlid)->firstOrFail() : null;
        Gate::authorize($rule ? 'update' : 'create', $rule ?? TaskRule::class);

        $members = $this->personals->pluck('id')->all();

        $this->validate([
            'trigger' => ['required', Rule::in(array_keys(Triggers::all()))],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'assignTo' => ['required', Rule::enum(TaskAssignTo::class)],
            'assigneeId' => [Rule::requiredIf($this->assignTo === TaskAssignTo::Member->value), 'nullable', Rule::in(array_map('strval', $members))],
            'dueInDays' => ['integer', 'min:0', 'max:60'],
        ], [
            'title.required' => __('Give the task a title.'),
            'description.required' => __('Say what has to be done.'),
            'assigneeId.required' => __('Pick who gets the tasks.'),
        ]);

        $trigger = Triggers::find($rule->trigger ?? $this->trigger);
        abort_if($trigger === null, 422);

        $attributes = [
            'params' => $trigger->normalize($this->params),
            'title' => trim($this->title),
            'description' => trim($this->description),
            'priority' => TaskPriority::from($this->priority),
            'assign_to' => TaskAssignTo::from($this->assignTo),
            'assignee_id' => $this->assignTo === TaskAssignTo::Member->value ? (int) $this->assigneeId : null,
            'due_in_days' => $this->hasDue ? $this->dueInDays : null,
            'enabled' => $this->enabled,
        ];

        if ($rule) {
            $rule->update($attributes);
        } else {
            TaskRule::query()->create([...$attributes, 'trigger' => $trigger->key(), 'created_by' => Auth::id()]);
        }

        unset($this->rules);
        Flux::modal('rule-form')->close();
        Flux::toast(variant: 'success', text: $rule ? __('Automation saved.') : __('Automation created. It runs within 15 minutes.'));
    }

    public function toggle(string $ulid): void
    {
        $rule = TaskRule::query()->where('ulid', $ulid)->firstOrFail();
        Gate::authorize('update', $rule);

        $rule->update(['enabled' => ! $rule->enabled]);
        unset($this->rules);

        Flux::toast(text: $rule->enabled ? __('Automation on.') : __('Automation off. Tasks it opened stay as they are.'));
    }

    public function delete(): void
    {
        $rule = TaskRule::query()->where('ulid', (string) $this->editingUlid)->firstOrFail();
        Gate::authorize('delete', $rule);

        $rule->delete();
        $this->editingUlid = null;
        unset($this->rules);

        Flux::modal('rule-form')->close();
        Flux::toast(variant: 'success', text: __('Automation deleted. Tasks it opened stay as they are.'));
    }

    public function runNow(ReconcileTaskRules $reconcile): void
    {
        Gate::authorize('create', TaskRule::class);

        $counts = $reconcile->handle((int) Auth::user()->current_team_id);
        unset($this->rules);

        Flux::toast(variant: 'success', text: __('Automations ran: :opened opened, :closed closed.', $counts));
    }

    private function useTriggerDefaults(): void
    {
        $trigger = Triggers::find($this->trigger) ?? Triggers::all()['phase_ending'];

        $this->trigger = $trigger->key();
        $this->params = $trigger->normalize([]);
        $this->title = $trigger->defaultTitle();
        $this->description = $trigger->defaultDescription();
    }

    public function render()
    {
        return $this->view()->title(__('Automations'));
    }
}; ?>

@php
    $current = App\Tasks\Triggers\Triggers::find($trigger);
@endphp

<x-kronofit.page width="wide" :title="__('Automations')" :description="__('Tasks the system opens on its own, and closes once the matter is resolved.')">
    <x-slot:context>
        <flux:link :href="route('tasks.index')" wire:navigate variant="subtle" class="inline-flex items-center gap-1 text-sm">
            <flux:icon.arrow-left variant="micro" class="size-3.5" />{{ __('Tasks') }}
        </flux:link>
    </x-slot:context>

    @if ($this->canManage)
        <x-slot:actions>
            <flux:button size="sm" icon="play" wire:click="runNow" data-test="rules-run">{{ __('Run now') }}</flux:button>
            <flux:button size="sm" variant="primary" icon="plus" wire:click="create" data-test="rule-new">{{ __('New automation') }}</flux:button>
        </x-slot:actions>
    @endif

    <div class="space-y-4">
        @unless ($this->canManage)
            <x-kronofit.alert tone="info" icon="information-circle" data-test="rules-read-only">{{ __('Only owners and admins of the team change the automations.') }}</x-kronofit.alert>
        @endunless

        <x-kronofit.rows data-test="rules">
            @foreach ($this->rules as $rule)
                @php
                    $ruleTrigger = $rule->trigger();
                @endphp
                <x-kronofit.row wire:key="rule-{{ $rule->ulid }}" :action="$this->canManage ? 'edit(\''.$rule->ulid.'\')' : null" data-test="rule">
                    <x-slot:leading>
                        @if ($this->canManage)
                            <span class="relative z-10">
                                <flux:switch :checked="$rule->enabled" wire:click="toggle('{{ $rule->ulid }}')" :aria-label="$rule->enabled ? __('Turn off :name', ['name' => $ruleTrigger?->label()]) : __('Turn on :name', ['name' => $ruleTrigger?->label()])" data-test="rule-toggle" />
                            </span>
                        @else
                            <x-kronofit.badge :tone="$rule->enabled ? 'success' : 'neutral'">{{ $rule->enabled ? __('On') : __('Off') }}</x-kronofit.badge>
                        @endif
                    </x-slot:leading>
                    <span @class(['text-ink-subtle' => ! $rule->enabled])>{{ $ruleTrigger?->summary($rule->params ?? []) ?? $rule->trigger }}</span>
                    <x-slot:meta>
                        <x-kronofit.meta :items="[
                            __('Opens: :title', ['title' => $rule->title]),
                            $rule->priority->label(),
                            $rule->assign_to === App\Enums\TaskAssignTo::Member ? $rule->assignee?->name : $rule->assign_to->label(),
                            $rule->due_in_days === null ? __('No due date') : trans_choice('Due the same day|Due in :count day|Due in :count days', $rule->due_in_days),
                        ]" />
                    </x-slot:meta>
                    <x-slot:trailing>
                        @if ($rule->open_tasks_count)
                            <x-kronofit.badge tone="info">{{ trans_choice(':count open|:count open', $rule->open_tasks_count) }}</x-kronofit.badge>
                        @endif
                    </x-slot:trailing>
                </x-kronofit.row>
            @endforeach
        </x-kronofit.rows>
    </div>

    @if ($this->canManage)
        <x-kronofit.drawer name="rule-form" size="md" :title="$editingUlid ? __('Edit automation') : __('New automation')">
            <form id="rule-form" wire:submit="save" class="space-y-5" data-test="rule-form">
                <flux:field>
                    <flux:label>{{ __('When') }}</flux:label>
                    <flux:select wire:model.live="trigger" :disabled="$editingUlid !== null" data-test="rule-trigger">
                        @foreach (App\Tasks\Triggers\Triggers::all() as $key => $option)
                            <flux:select.option :value="$key">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @if ($current)
                        <flux:description>{{ $current->summary($params) }}</flux:description>
                    @endif
                </flux:field>

                @foreach ($current?->params() ?? [] as $name => $spec)
                    <flux:field wire:key="param-{{ $trigger }}-{{ $name }}">
                        <flux:label>{{ $spec['label'] }}</flux:label>
                        <x-kronofit.stepper wire:model.live.debounce.300ms="params.{{ $name }}" :label="$spec['label']" :min="$spec['min']" :max="$spec['max']" />
                    </flux:field>
                @endforeach

                <flux:input wire:model="title" :label="__('Task title')" required data-test="rule-title" />
                <flux:textarea wire:model="description" :label="__('Task description')" rows="3" required data-test="rule-description" />
                @if ($current)
                    <p class="-mt-3 text-xs text-ink-subtle">
                        {{ __('They can use') }}
                        @foreach ($current->placeholders() as $placeholder)
                            <code class="rounded bg-surface-2 px-1 py-0.5 text-ink-muted">{{ '{'.$placeholder.'}' }}</code>
                        @endforeach
                    </p>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="priority" :label="__('Priority')">
                        @foreach (App\Enums\TaskPriority::cases() as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model.live="assignTo" :label="__('Assigned to')" data-test="rule-assign-to">
                        @foreach (App\Enums\TaskAssignTo::cases() as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                @if ($assignTo === App\Enums\TaskAssignTo::Member->value)
                    <flux:select wire:model="assigneeId" :label="__('Team member')" data-test="rule-assignee">
                        <flux:select.option value="">{{ __('Pick someone') }}</flux:select.option>
                        @foreach ($this->personals as $member)
                            <flux:select.option :value="(string) $member->id">{{ $member->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif

                <flux:field>
                    <flux:checkbox wire:model.live="hasDue" :label="__('With a due date')" data-test="rule-has-due" />
                    @if ($hasDue)
                        <div class="mt-2 flex items-center gap-2">
                            <x-kronofit.stepper wire:model="dueInDays" :label="__('Days after it opens')" :min="0" :max="60" />
                            <span class="text-sm text-ink-muted">{{ __('days after it opens') }}</span>
                        </div>
                    @endif
                </flux:field>

                <flux:switch wire:model="enabled" :label="__('On')" data-test="rule-enabled" />
            </form>

            <x-slot:footer>
                @if ($editingUlid)
                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete" wire:kf-confirm="{{ __('Delete this automation?') }}" data-confirm-body="{{ __('Tasks it opened stay as they are.') }}" data-confirm-label="{{ __('Delete') }}" data-test="rule-delete">{{ __('Delete') }}</flux:button>
                @endif
                <flux:spacer />
                <flux:modal.close>
                    <flux:button size="sm" variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button size="sm" variant="primary" type="submit" form="rule-form" data-test="rule-save">{{ __('Save') }}</flux:button>
            </x-slot:footer>
        </x-kronofit.drawer>
    @endif
</x-kronofit.page>
