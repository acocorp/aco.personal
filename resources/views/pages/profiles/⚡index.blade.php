<?php

use App\Actions\ProfileTemplates\StudentTagName;
use App\Models\ProfileTemplate;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profiles')] class extends Component {
    public ?int $editingId = null;

    public string $name = '';

    /** Comma separated, as typed in the form. */
    public string $tags = '';

    public function mount(): void
    {
        Gate::authorize('create', ProfileTemplate::class);
    }

    public function create(): void
    {
        $this->reset('editingId', 'name', 'tags');
        $this->resetValidation();

        Flux::modal('profile-form')->show();
    }

    public function edit(int $templateId): void
    {
        $template = ProfileTemplate::findOrFail($templateId);
        Gate::authorize('update', $template);

        $this->editingId = $template->id;
        $this->name = $template->name;
        $this->tags = implode(', ', $template->tags);
        $this->resetValidation();

        Flux::modal('profile-form')->show();
    }

    public function save(): void
    {
        $template = $this->editingId ? ProfileTemplate::findOrFail($this->editingId) : null;

        $template ? Gate::authorize('update', $template) : Gate::authorize('create', ProfileTemplate::class);

        $this->validate([
            'name' => [
                'required', 'string', 'max:60',
                Rule::unique('profile_templates', 'name')
                    ->where('team_id', Auth::user()->current_team_id)
                    ->ignore($template?->id),
            ],
            'tags' => ['nullable', 'string', 'max:600'],
        ]);

        $tags = collect(explode(',', $this->tags))
            ->map(fn (string $tag) => StudentTagName::normalize($tag))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $template
            ? $template->update(['name' => $this->name, 'tags' => $tags])
            : ProfileTemplate::create(['name' => $this->name, 'tags' => $tags]);

        Flux::modal('profile-form')->close();
        Flux::toast(variant: 'success', text: __('Profile saved.'));

        unset($this->templates);
    }

    public function delete(int $templateId): void
    {
        $template = ProfileTemplate::findOrFail($templateId);
        Gate::authorize('delete', $template);

        $template->delete();

        Flux::toast(variant: 'success', text: __('Profile deleted.'));

        unset($this->templates);
    }

    /**
     * @return Collection<int, ProfileTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        return ProfileTemplate::orderBy('name')->get();
    }

    /**
     * Students each profile was applied to, by profile id.
     *
     * @return Collection<int, int>
     */
    #[Computed]
    public function usage(): Collection
    {
        return Student::query()
            ->whereNotNull('profile_template_id')
            ->groupBy('profile_template_id')
            ->selectRaw('profile_template_id, count(*) as total')
            ->pluck('total', 'profile_template_id');
    }
}; ?>

<x-kronofit.page width="wide" :title="__('Profiles')" :description="__('Student profiles with the tags they bring. Applying one to a student copies its tags.')">
    <x-slot:actions>
        <flux:button variant="primary" icon="plus" size="sm" wire:click="create" data-test="new-profile-button">{{ __('New profile') }}</flux:button>
    </x-slot:actions>

    @if ($this->templates->isEmpty())
        <x-kronofit.empty-state icon="tag" :title="__('No profiles yet.')" :description="__('A profile, like “Senior” or “Pregnant”, fills a student in with its tags at once.')">
            <x-slot:actions>
                <flux:button size="sm" variant="primary" icon="plus" wire:click="create">{{ __('New profile') }}</flux:button>
            </x-slot:actions>
        </x-kronofit.empty-state>
    @else
        <x-kronofit.rows>
            @foreach ($this->templates as $template)
                @php
                    $students = (int) ($this->usage[$template->id] ?? 0);
                @endphp
                <x-kronofit.row :action="'edit('.$template->id.')'" wire:key="profile-{{ $template->id }}" data-test="profile-row">
                    <x-slot:leading>
                        <div class="grid size-8 place-items-center rounded-md bg-selected text-ink-subtle"><flux:icon.tag variant="micro" class="size-4" /></div>
                    </x-slot:leading>
                    {{ $template->name }}
                    <x-slot:meta>
                        <span class="whitespace-normal">
                            {{ trans_choice(':count student|:count students', $students) }}
                            · {{ $template->tags ? implode(', ', $template->tags) : __('No tags') }}
                        </span>
                    </x-slot:meta>
                    <x-slot:trailing>
                        <x-kronofit.icon-button icon="pencil" :label="__('Edit :name', ['name' => $template->name])" wire:click="edit({{ $template->id }})" />
                        <x-kronofit.icon-button
                            icon="trash"
                            :label="__('Delete :name', ['name' => $template->name])"
                            wire:click="delete({{ $template->id }})"
                            wire:kf-confirm="{{ __('Delete the profile :name? Students keep their tags.', ['name' => $template->name]) }}"
                            data-confirm-label="{{ __('Delete') }}"
                        />
                    </x-slot:trailing>
                </x-kronofit.row>
            @endforeach
        </x-kronofit.rows>
    @endif

    <x-kronofit.dialog name="profile-form" :title="$editingId ? __('Edit profile') : __('New profile')" focusable>
        <form wire:submit="save" class="space-y-5">
            <flux:input wire:model="name" :label="__('Name')" required data-test="profile-name" />
            <flux:input wire:model="tags" :label="__('Tags')" :description="__('Separate with commas.')" :placeholder="__('e.g., beginner, low back pain')" data-test="profile-tags" />

            <x-kronofit.form-actions>
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="profile-save">{{ __('Save') }}</flux:button>
            </x-kronofit.form-actions>
        </form>
    </x-kronofit.dialog>
</x-kronofit.page>
