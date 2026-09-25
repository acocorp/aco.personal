<?php

use App\Actions\ProfileTemplates\ApplyProfileTemplate;
use App\Actions\ProfileTemplates\StudentTagName;
use App\Models\ProfileTemplate;
use App\Models\Student;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public const MAX_TAGS = 30;

    public Student $student;

    public ?int $templateId = null;

    public string $newTag = '';

    public function mount(Student $student): void
    {
        $this->student = $student;
        $this->templateId = $student->profile_template_id;
    }

    public function applyTemplate(ApplyProfileTemplate $apply): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['templateId' => ['required', 'integer']]);

        $apply->handle($this->student, ProfileTemplate::findOrFail($this->templateId));

        $this->student->refresh();
        unset($this->tags);

        Flux::toast(variant: 'success', text: __('Profile applied.'));
    }

    public function addTag(): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['newTag' => ['required', 'string', 'max:'.StudentTagName::MAX_LENGTH]]);

        if ($this->student->tags()->count() >= self::MAX_TAGS) {
            $this->addError('newTag', __('A student can have at most :max tags.', ['max' => self::MAX_TAGS]));

            return;
        }

        $this->student->tags()->firstOrCreate(['name' => StudentTagName::normalize($this->newTag)]);

        $this->reset('newTag');
        unset($this->tags);
    }

    public function removeTag(int $tagId): void
    {
        Gate::authorize('update', $this->student);

        $this->student->tags()->whereKey($tagId)->delete();

        unset($this->tags);
    }

    /**
     * @return Collection<int, ProfileTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        return ProfileTemplate::orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function tags(): Collection
    {
        return $this->student->tags()->get();
    }
}; ?>

<flux:card class="space-y-5">
    <div>
        <flux:heading>{{ __('Profile and tags') }}</flux:heading>
        <flux:text>{{ __('A profile fills in common tags. Adjust them as you get to know the student.') }}</flux:text>
    </div>

    @can('update', $student)
        <form wire:submit="applyTemplate" class="flex flex-col gap-2 sm:flex-row sm:items-end">
            <flux:select wire:model="templateId" :label="__('Profile')" :placeholder="__('Choose a profile')" class="sm:max-w-xs" data-test="profile-select">
                @foreach ($this->templates as $template)
                    <flux:select.option :value="$template->id">{{ $template->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit" data-test="profile-apply">{{ __('Apply') }}</flux:button>
        </form>
    @endcan

    <div class="flex flex-wrap gap-2" data-test="student-tags">
        @forelse ($this->tags as $tag)
            <flux:badge wire:key="tag-{{ $tag->id }}">
                {{ $tag->name }}
                @can('update', $student)
                    <flux:badge.close wire:click="removeTag({{ $tag->id }})" :aria-label="__('Remove :name', ['name' => $tag->name])" />
                @endcan
            </flux:badge>
        @empty
            <flux:text>{{ __('No tags yet.') }}</flux:text>
        @endforelse
    </div>

    @can('update', $student)
        <form wire:submit="addTag" class="flex gap-2">
            <flux:input wire:model="newTag" :placeholder="__('Add a tag, e.g., hypertension')" :maxlength="App\Actions\ProfileTemplates\StudentTagName::MAX_LENGTH" class="sm:max-w-xs" data-test="tag-input" />
            <flux:button type="submit" icon="plus" :aria-label="__('Add tag')" />
        </form>
        <flux:error name="newTag" />
    @endcan
</flux:card>
