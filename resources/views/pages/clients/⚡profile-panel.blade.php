<?php

use App\Actions\ProfileTemplates\Apply;
use App\Actions\ProfileTemplates\ClientTagName;
use App\Models\ProfileTemplate;
use App\Models\Client;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public const MAX_TAGS = 30;

    public Client $client;

    public ?int $templateId = null;

    public string $newTag = '';

    public function mount(Client $client): void
    {
        $this->client = $client;
        $this->templateId = $client->profile_template_id;
    }

    public function applyTemplate(Apply $apply): void
    {
        Gate::authorize('update', $this->client);

        $this->validate(['templateId' => ['required', 'integer']]);

        $apply->handle($this->client, ProfileTemplate::findOrFail($this->templateId));

        $this->client->refresh();
        unset($this->tags);

        Flux::toast(variant: 'success', text: __('Profile applied.'));
    }

    public function addTag(): void
    {
        Gate::authorize('update', $this->client);

        $this->validate(['newTag' => ['required', 'string', 'max:'.ClientTagName::MAX_LENGTH]]);

        if ($this->client->tags()->count() >= self::MAX_TAGS) {
            $this->addError('newTag', __('A client can have at most :max tags.', ['max' => self::MAX_TAGS]));

            return;
        }

        $this->client->tags()->firstOrCreate(['name' => ClientTagName::normalize($this->newTag)]);

        $this->reset('newTag');
        unset($this->tags);
    }

    public function removeTag(int $tagId): void
    {
        Gate::authorize('update', $this->client);

        $this->client->tags()->whereKey($tagId)->delete();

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
        return $this->client->tags()->get();
    }
}; ?>

@php
    $canEdit = auth()->user()->can('update', $client);
@endphp

<x-aco.section :title="__('Profile and tags')">
    <div class="divide-y divide-line card">
        <div class="space-y-2 p-4">
            <h3 class="eyebrow">{{ __('Profile') }}</h3>
            @if (! $canEdit)
                <p class="text-sm text-ink">{{ $client->profileTemplate?->name ?? __('None') }}</p>
            @elseif ($this->templates->isEmpty())
                <p class="text-sm text-ink-subtle">
                    {{ __('No profiles yet.') }}
                    <flux:link :href="route('profiles.index')" wire:navigate class="text-sm">{{ __('New profile') }}</flux:link>
                </p>
            @else
                <form wire:submit="applyTemplate" class="flex gap-2">
                    <flux:select wire:model="templateId" :aria-label="__('Profile')" :placeholder="__('Choose a profile')" class="min-w-0 flex-1" data-test="profile-select">
                        @foreach ($this->templates as $template)
                            <flux:select.option :value="$template->id">{{ $template->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button type="submit" data-test="profile-apply">{{ __('Apply') }}</flux:button>
                </form>
                <p class="text-xs text-ink-subtle">{{ __('A profile fills in common tags. Adjust them as you get to know the client.') }}</p>
            @endif
        </div>

        <div class="space-y-3 p-4">
            <h3 class="eyebrow">{{ __('Tags') }}</h3>
            <div class="flex flex-wrap gap-1.5" data-test="client-tags">
                @forelse ($this->tags as $tag)
                    <x-aco.chip :remove="$canEdit ? 'removeTag('.$tag->id.')' : null" :label="$tag->name" wire:key="tag-{{ $tag->id }}">{{ $tag->name }}</x-aco.chip>
                @empty
                    <p class="text-sm text-ink-subtle">{{ __('No tags yet.') }}</p>
                @endforelse
            </div>

            @if ($canEdit)
                <div>
                    <form wire:submit="addTag" class="flex gap-2">
                        <flux:input wire:model="newTag" :aria-label="__('Add tag')" :placeholder="__('Add a tag, e.g., prefers mornings')" :maxlength="App\Actions\ProfileTemplates\ClientTagName::MAX_LENGTH" class="min-w-0 flex-1" data-test="tag-input" />
                        <flux:button type="submit" icon="plus" :aria-label="__('Add tag')" />
                    </form>
                    <flux:error name="newTag" />
                </div>
            @endif
        </div>
    </div>
</x-aco.section>
