<?php

use App\Livewire\Concerns\ManagesTemplateDetails;
use App\Models\ProgramTemplate;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Schedules')] class extends Component {
    use ManagesTemplateDetails;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $tag = '';

    public ?int $editingId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', ProgramTemplate::class);
    }

    /**
     * @return Collection<int, ProgramTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        $search = trim($this->search);

        return ProgramTemplate::query()
            ->with(['author:id,name', 'workouts' => fn ($query) => $query->withCount('items')->with('items')])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('description', "%{$search}%")
                ->orWhereRaw('tags::text ilike ?', ["%{$search}%"])))
            ->when($this->tag !== '', fn (Builder $query) => $query->whereJsonContains('tags', $this->tag))
            ->latest('updated_at')
            ->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function allTags(): array
    {
        return ProgramTemplate::query()->pluck('tags')->flatten()->unique()->sort()->values()->all();
    }

    #[Computed]
    public function hasAny(): bool
    {
        return ProgramTemplate::query()->exists();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'tag');
    }

    public function create(): void
    {
        Gate::authorize('create', ProgramTemplate::class);

        $this->editingId = null;
        $this->fillTemplateDetails();

        Flux::modal('template-form')->show();
    }

    public function edit(int $templateId): void
    {
        $template = ProgramTemplate::findOrFail($templateId);
        Gate::authorize('update', $template);

        $this->editingId = $template->id;
        $this->fillTemplateDetails($template);

        Flux::modal('template-form')->show();
    }

    public function save(): void
    {
        if ($this->editingId !== null) {
            $template = ProgramTemplate::findOrFail($this->editingId);
            Gate::authorize('update', $template);

            $template->update($this->validatedTemplateDetails());

            Flux::modal('template-form')->close();
            Flux::toast(variant: 'success', text: __('Schedule saved.'));
            unset($this->templates, $this->allTags);

            return;
        }

        Gate::authorize('create', ProgramTemplate::class);

        $template = ProgramTemplate::create([...$this->validatedTemplateDetails(), 'user_id' => Auth::id()]);

        Flux::toast(variant: 'success', text: __('Schedule created. Now add its workouts.'));

        $this->redirectRoute('templates.show', $template, navigate: true);
    }

    public function delete(int $templateId): void
    {
        $template = ProgramTemplate::findOrFail($templateId);
        Gate::authorize('delete', $template);

        $template->delete();

        Flux::toast(variant: 'success', text: __('Schedule deleted. Phases created from it stay as they are.'));
        unset($this->templates, $this->allTags, $this->hasAny);
    }
}; ?>

<x-aco.page width="wide" :title="__('Schedules')" :description="__('Training phase templates')">
    <x-slot:actions>
        @can('create', App\Models\ProgramTemplate::class)
            <flux:button variant="primary" icon="plus" size="sm" wire:click="create" data-test="template-new">{{ __('New schedule') }}</flux:button>
        @endcan
    </x-slot:actions>

    @if (! $this->hasAny)
        <x-aco.empty-state
            icon="rectangle-stack"
            :title="__('No schedules yet.')"
            :description="__('A schedule is a phase you reuse, like “Hypertrophy · Beginner” with workouts A, B and C. Build it once and apply it to any client.')"
            data-test="templates-empty"
        >
            @can('create', App\Models\ProgramTemplate::class)
                <x-slot:actions>
                    <flux:button size="sm" variant="primary" icon="plus" wire:click="create">{{ __('New schedule') }}</flux:button>
                </x-slot:actions>
            @endcan
        </x-aco.empty-state>
    @else
        <div class="space-y-4">
            @if ($this->allTags)
                <x-aco.search
                    wire:model.live.debounce.250ms="search"
                    shortcut
                    :placeholder="__('Search schedules...')"
                    :count="$tag !== '' ? 1 : 0"
                    :clear="$tag !== '' || trim($search) !== '' ? 'clearFilters' : null"
                    :result="trans_choice('See :count schedule|See :count schedules', $this->templates->count())"
                    class="max-w-2xl"
                    data-test="template-search"
                >
                    <x-slot:applied>
                        @if ($tag !== '')
                            <x-aco.chip remove="$set('tag', '')">{{ $tag }}</x-aco.chip>
                        @endif
                    </x-slot:applied>

                    <x-slot:filters>
                        <x-aco.filter-group :title="__('Tags')">
                            <flux:radio.group wire:model.live="tag" class="space-y-1" data-test="template-tag-filter">
                                <flux:radio value="" :label="__('All')" />
                                @foreach ($this->allTags as $name)
                                    <flux:radio :value="$name" :label="$name" wire:key="tag-{{ $name }}" />
                                @endforeach
                            </flux:radio.group>
                        </x-aco.filter-group>
                    </x-slot:filters>
                </x-aco.search>
            @else
                <x-aco.search wire:model.live.debounce.250ms="search" :placeholder="__('Search schedules...')" shortcut class="max-w-md" data-test="template-search" />
            @endif

            @if ($this->templates->isEmpty())
                <x-aco.empty-state icon="magnifying-glass" :title="__('No schedule matches.')" data-test="templates-no-match">
                    <x-slot:actions>
                        <flux:button size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                    </x-slot:actions>
                </x-aco.empty-state>
            @else
                <ul role="list" class="divide-y divide-line overflow-hidden card" wire:loading.class="opacity-60" wire:target="search,tag,clearFilters" data-test="templates">
                    @foreach ($this->templates as $template)
                        <x-workout.phase-card
                            :workouts="$template->workouts"
                            :title="$template->name"
                            :href="route('templates.show', $template)"
                            :meta="[
                                trans_choice(':count week|:count weeks', $template->duration_weeks),
                                trans_choice(':count workout|:count workouts', $template->workouts->count()),
                            ]"
                            :author="$template->author"
                            :created-at="$template->created_at"
                            wire:key="template-{{ $template->id }}"
                            data-test="template-row"
                        >
                            @if ($template->description)
                                <x-slot:description>
                                    <p class="mt-0.5 line-clamp-2 text-sm text-ink-muted">{{ $template->description }}</p>
                                </x-slot:description>
                            @endif
                            @if ($template->tags)
                                <x-slot:tags>
                                    <span>{{ implode(' · ', $template->tags) }}</span>
                                </x-slot:tags>
                            @endif

                            <x-slot:actions>
                                <flux:button size="sm" :href="route('templates.show', $template)" wire:navigate class="max-sm:hidden">{{ __('Open') }}</flux:button>
                                @canany(['update', 'delete'], $template)
                                    <flux:dropdown align="end">
                                        <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Options for :name', ['name' => $template->name])" data-test="template-row-menu" />
                                        <flux:menu>
                                            @can('update', $template)
                                                <flux:menu.item icon="pencil" wire:click="edit({{ $template->id }})" data-test="template-row-edit">{{ __('Edit details') }}</flux:menu.item>
                                            @endcan
                                            @can('delete', $template)
                                                <flux:menu.separator />
                                                <flux:menu.item
                                                    icon="trash"
                                                    variant="danger"
                                                    wire:click="delete({{ $template->id }})"
                                                    wire:aco-confirm="{{ __('Delete the schedule :name?', ['name' => $template->name]) }}"
                                                    data-confirm-body="{{ __('Phases already created from it stay as they are. Its public links stop working.') }}"
                                                    data-confirm-label="{{ __('Delete') }}"
                                                    data-test="template-row-delete"
                                                >{{ __('Delete schedule') }}</flux:menu.item>
                                            @endcan
                                        </flux:menu>
                                    </flux:dropdown>
                                @endcanany
                            </x-slot:actions>
                        </x-workout.phase-card>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <x-aco.dialog name="template-form" :title="$editingId ? __('Edit schedule') : __('New schedule')" :description="$editingId ? null : __('The basics now; the workouts come right after.')" focusable>
        <form wire:submit="save" class="space-y-5">
            @include('pages.templates.details-fields')

            <x-aco.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="template-save">{{ $editingId ? __('Save') : __('Create schedule') }}</flux:button>
            </x-aco.form-actions>
        </form>
    </x-aco.dialog>
</x-aco.page>
