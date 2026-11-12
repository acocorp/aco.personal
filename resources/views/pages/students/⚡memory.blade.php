<?php

use App\Actions\Students\AddStudentNote;
use App\Models\Student;
use App\Services\StudentContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "What I need to know": the student's contextual memory beside the follow-up.
 * Goal, profile and tags, restrictions, the latest notes and, when missing, the
 * consent. Written as text, not badges. Only a new note is written here; the rest
 * is edited in the Details tab.
 */
new class extends Component {
    #[Locked]
    public Student $student;

    public string $body = '';

    public function mount(Student $student): void
    {
        Gate::authorize('view', $student);

        $this->student = $student;
    }

    #[Computed]
    public function context(): StudentContext
    {
        return StudentContext::for($this->student, Auth::user());
    }

    public function addNote(AddStudentNote $addNote): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['body' => ['required', 'string', 'max:2000']]);

        $addNote->handle(Auth::user(), $this->student, $this->body);

        $this->reset('body');
        unset($this->context);

        $this->dispatch('aco-note-added');
        $this->dispatch('student-history-changed');
    }

    #[On('student-history-changed')]
    #[On('student-consent-changed')]
    public function refreshMemory(): void
    {
        $this->student->refresh();
        unset($this->context);
    }
}; ?>

@php
    $memory = $this->context->memory();
    $canEdit = $this->context->canEdit();
    $template = $memory['template'];
    $tags = $memory['tags']->pluck('name')->implode(', ');
    $link = 'font-medium text-ink underline-offset-2 hover:underline focus-ring';
@endphp

<aside aria-labelledby="memory-{{ $student->ulid }}" class="lg:sticky lg:top-6 lg:rounded-lg lg:border lg:border-line lg:bg-surface lg:px-4 lg:pt-4 lg:pb-2" data-test="memory">
    <h2 id="memory-{{ $student->ulid }}" class="text-sm font-semibold text-ink">{{ __('What I need to know') }}</h2>

    <div class="mt-2 divide-y divide-line text-sm">
        <div class="py-3" data-test="memory-goal">
            <h3 class="eyebrow">{{ __('Goal') }}</h3>
            @if ($memory['goals']->isNotEmpty() || filled($memory['goal']))
                @if ($memory['goals']->isNotEmpty())
                    <div class="mt-1.5 flex flex-wrap gap-1.5" data-test="memory-goals">
                        @foreach ($memory['goals'] as $goal)
                            <x-aco.chip>{{ $goal->label() }}</x-aco.chip>
                        @endforeach
                    </div>
                @endif
                @if (filled($memory['goal']))
                    <p class="mt-1.5 line-clamp-3 whitespace-pre-line text-ink">{{ $memory['goal'] }}</p>
                @endif
            @else
                <p class="mt-1 text-ink-subtle">
                    {{ __('No goal recorded') }}
                    @if ($canEdit)
                        · <a href="{{ route('students.edit', $student) }}" wire:navigate class="{{ $link }}">{{ __('Add') }}</a>
                    @endif
                </p>
            @endif
        </div>

        <div class="py-3" data-test="memory-profile">
            <h3 class="eyebrow">{{ __('Profile') }}</h3>
            @if ($template || $tags !== '')
                <p class="mt-1 text-ink">
                    {{ $template?->name }}@if ($template && $tags !== '') <span class="text-ink-muted">— {{ $tags }}</span>@elseif ($tags !== '')<span class="text-ink-muted">{{ $tags }}</span>@endif
                </p>
            @else
                <p class="mt-1 text-ink-subtle">
                    {{ __('No profile') }}
                    @if ($canEdit)
                        · <a href="#dados" class="{{ $link }}">{{ __('Apply') }}</a>
                    @endif
                </p>
            @endif
        </div>

        <div class="py-3" data-test="memory-restrictions">
            <h3 class="eyebrow">{{ __('Restrictions') }}</h3>
            @if ($memory['restrictions']->isNotEmpty())
                <ul role="list" class="mt-1 space-y-1.5">
                    @foreach ($memory['restrictions'] as $restriction)
                        <li wire:key="memory-restriction-{{ $restriction->id }}">
                            <span class="text-ink">{{ $restriction->target_name }}</span>@if ($restriction->target_type === App\Enums\RestrictionTarget::MuscleGroup) <span class="text-ink-subtle">({{ __('whole region') }})</span>@endif
                            · <span @class(['text-danger' => $restriction->severity === App\Enums\RestrictionSeverity::Avoid, 'text-warning' => $restriction->severity === App\Enums\RestrictionSeverity::Caution])>{{ $restriction->severity->label() }}</span>
                            @if ($restriction->note)
                                <span class="block truncate text-xs text-ink-subtle">{{ $restriction->note }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @elseif ($memory['consent'])
                <p class="mt-1 text-ink-subtle">{{ __('No restrictions recorded.') }}</p>
            @endif

            @unless ($memory['consent'])
                <p class="mt-1 text-ink-subtle" data-test="memory-consent">
                    {{ __('No consent for health information') }}
                    @if ($canEdit)
                        · <flux:modal.trigger name="health-consent"><button type="button" class="{{ $link }}" data-test="memory-consent-open">{{ __('Record') }}</button></flux:modal.trigger>
                    @endif
                </p>
            @endunless
        </div>

        <div
            class="py-3"
            x-data="{ open: false, write() { this.open = true; setTimeout(() => this.$refs.composer?.querySelector('textarea')?.focus(), 60); } }"
            x-on:aco-new-note.window="write()"
            x-on:aco-note-added.window="open = false"
            data-test="memory-notes"
        >
            <h3 class="eyebrow">{{ __('Latest notes') }}</h3>

            @if ($memory['notes']->isEmpty())
                <p class="mt-1 text-ink-subtle">{{ __('No notes yet.') }}</p>
            @else
                <ul role="list" class="mt-1.5 space-y-3">
                    @foreach ($memory['notes'] as $note)
                        <li wire:key="memory-note-{{ $note->id }}">
                            <p class="line-clamp-3 whitespace-pre-line text-ink">“{{ $note->body }}”</p>
                            <p class="mt-0.5 text-xs text-ink-subtle">
                                <x-aco.meta :items="[$note->author?->name, $note->created_at?->diffForHumans()]" />
                            </p>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($canEdit)
                <div class="mt-3">
                    <button type="button" x-show="! open" x-on:click="write()" class="text-sm {{ $link }}" data-test="memory-note-new">+ {{ __('New note') }}</button>

                    <form x-show="open" x-cloak wire:submit="addNote" class="space-y-2" x-ref="composer">
                        <flux:textarea wire:model="body" rows="2" :aria-label="__('New note')" :placeholder="$memory['consent'] ? __('A note for the next time, e.g., prefers machines, knee sore on Mondays') : __('A note for the next time, e.g., prefers machines, trains before work')" data-test="memory-note-body" />
                        @unless ($memory['consent'])
                            <p class="text-xs text-ink-subtle">{{ __('No health consent on record yet: leave injuries and health conditions out of the notes for now.') }}</p>
                        @endunless
                        <div class="flex justify-end gap-2">
                            <flux:button size="sm" variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</flux:button>
                            <flux:button size="sm" type="submit" data-test="memory-note-save">{{ __('Save note') }}</flux:button>
                        </div>
                    </form>
                </div>
            @endif

            @if ($memory['notes']->isNotEmpty())
                <a href="#historico" class="mt-3 inline-block text-xs text-ink-muted underline-offset-2 hover:text-ink hover:underline focus-ring">{{ __('See all') }}</a>
            @endif
        </div>
    </div>
</aside>
