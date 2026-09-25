<?php

use App\Actions\ProfileTemplates\StudentTagName;
use App\Models\ProfileTemplate;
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
}; ?>

<section class="w-full max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Profiles') }}</flux:heading>
            <flux:subheading>{{ __('Student profiles with the tags they bring. Applying one to a student copies its tags.') }}</flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create" data-test="new-profile-button">{{ __('New profile') }}</flux:button>
    </div>

    <div class="space-y-3">
        @forelse ($this->templates as $template)
            <div wire:key="profile-{{ $template->id }}" class="flex items-start justify-between gap-4 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" data-test="profile-row">
                <div class="min-w-0 space-y-2">
                    <div class="font-medium">{{ $template->name }}</div>
                    <div class="flex flex-wrap gap-1">
                        @forelse ($template->tags as $tag)
                            <flux:badge size="sm">{{ $tag }}</flux:badge>
                        @empty
                            <flux:text class="text-sm">{{ __('No tags') }}</flux:text>
                        @endforelse
                    </div>
                </div>

                <div class="flex shrink-0 gap-1">
                    <flux:button variant="ghost" size="sm" icon="pencil" wire:click="edit({{ $template->id }})" :aria-label="__('Edit :name', ['name' => $template->name])" />
                    <flux:button
                        variant="ghost"
                        size="sm"
                        icon="trash"
                        wire:click="delete({{ $template->id }})"
                        wire:confirm="{{ __('Delete the profile :name? Students keep their tags.', ['name' => $template->name]) }}"
                        :aria-label="__('Delete :name', ['name' => $template->name])"
                    />
                </div>
            </div>
        @empty
            <div class="rounded-lg border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
                <flux:heading>{{ __('No profiles yet.') }}</flux:heading>
            </div>
        @endforelse
    </div>

    <flux:modal name="profile-form" focusable class="max-w-lg">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Edit profile') : __('New profile') }}</flux:heading>

            <flux:input wire:model="name" :label="__('Name')" required data-test="profile-name" />
            <flux:input wire:model="tags" :label="__('Tags')" :description="__('Separate with commas.')" :placeholder="__('e.g., beginner, low back pain')" data-test="profile-tags" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="profile-save">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
