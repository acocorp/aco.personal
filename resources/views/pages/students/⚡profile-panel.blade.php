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

<x-kronofit.section :title="__('Profile and tags')" :description="__('A profile fills in common tags. Adjust them as you get to know the student.')">
    @can('update', $student)
        <form wire:submit="applyTemplate" class="flex items-end gap-2">
            <flux:select wire:model="templateId" :label="__('Profile')" :placeholder="__('Choose a profile')" class="min-w-0 flex-1" data-test="profile-select">
                @foreach ($this->templates as $template)
                    <flux:select.option :value="$template->id">{{ $template->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit" data-test="profile-apply">{{ __('Apply') }}</flux:button>
        </form>
    @endcan

    <div class="flex flex-wrap gap-1.5" data-test="student-tags">
        @forelse ($this->tags as $tag)
            <x-kronofit.chip :remove="auth()->user()->can('update', $student) ? 'removeTag('.$tag->id.')' : null" :label="$tag->name" wire:key="tag-{{ $tag->id }}">{{ $tag->name }}</x-kronofit.chip>
        @empty
            <p class="text-sm text-ink-subtle">{{ __('No tags yet.') }}</p>
        @endforelse
    </div>

    @can('update', $student)
        <form wire:submit="addTag" class="flex gap-2">
            <flux:input wire:model="newTag" :placeholder="__('Add a tag, e.g., prefers mornings')" :maxlength="App\Actions\ProfileTemplates\StudentTagName::MAX_LENGTH" class="min-w-0 flex-1" data-test="tag-input" />
            <flux:button type="submit" icon="plus" :aria-label="__('Add tag')" />
        </form>
        <flux:error name="newTag" />
    @endcan
</x-kronofit.section>
