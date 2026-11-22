<?php

use App\Actions\Students\AddStudentNote;
use App\Actions\Students\DescribeActivity;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\StudentNote;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

new class extends Component {
    public const LIMIT = 50;

    public Student $student;

    public string $body = '';

    public function mount(Student $student): void
    {
        $this->student = $student;
    }

    public function addNote(AddStudentNote $addNote): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['body' => ['required', 'string', 'max:2000']]);

        $addNote->handle(Auth::user(), $this->student, $this->body);

        $this->reset('body');
        unset($this->entries);
        $this->dispatch('student-history-changed');
        $this->dispatch('aco-note-added');
    }

    public function deleteNote(int $noteId): void
    {
        Gate::authorize('update', $this->student);

        $note = $this->student->notes()->findOrFail($noteId);

        abort_unless($this->canDeleteNote($note), 403);

        $note->delete();

        unset($this->entries);
        $this->dispatch('student-history-changed');
    }

    #[On('student-history-changed')]
    public function refreshEntries(): void
    {
        // The consent may have changed in the health panel.
        $this->student->refresh();
        unset($this->entries);
    }

    /**
     * Notes and logged events, newest first, each with the icon of its type. Logged workouts
     * stay out: they have their own list beside this one (a removal still shows here).
     *
     * @return Collection<int, array{key: string, at: \Illuminate\Support\Carbon, author: ?string, text: string, icon: string, note: bool, deletable: bool, id: ?int}>
     */
    #[Computed]
    public function entries(): Collection
    {
        $notes = $this->student->notes()->with('author:id,name')->limit(self::LIMIT)->get()
            ->map(fn (StudentNote $note) => [
                'key' => 'note-'.$note->id,
                'at' => $note->created_at,
                'author' => $note->author?->name,
                'text' => $note->body,
                'icon' => 'chat-bubble-bottom-center-text',
                'note' => true,
                'deletable' => $this->canDeleteNote($note),
                'id' => $note->id,
            ]);

        $events = Activity::query()->forSubject($this->student)->where('event', '!=', 'session_logged')->with('causer')->latest()->limit(self::LIMIT)->get()
            ->map(fn (Activity $activity) => [
                'key' => 'activity-'.$activity->id,
                'at' => $activity->created_at,
                'author' => $activity->causer instanceof User ? $activity->causer->name : null,
                'text' => app(DescribeActivity::class)->handle($activity),
                'icon' => match ($activity->event) {
                    'created', 'signup_completed' => 'user-plus',
                    'restriction_added', 'restriction_updated', 'restriction_removed' => 'heart',
                    'consent_recorded', 'consent_revoked' => 'shield-check',
                    'session_removed' => 'clipboard-document-check',
                    default => 'pencil-square',
                },
                'note' => false,
                'deletable' => false,
                'id' => null,
            ])
            ->filter(fn (array $entry) => $entry['text'] !== '');

        return $notes->concat($events)->sortByDesc('at')->take(self::LIMIT)->values();
    }

    private function canDeleteNote(StudentNote $note): bool
    {
        $user = Auth::user();

        return $note->author_id === $user->id
            || (bool) $user->teamRole($this->student->team)?->isAtLeast(TeamRole::Admin);
    }
}; ?>

{{-- Notes and what changed, by day. "New note" opens the composer, as on the follow-up's notes. --}}
<x-aco.section
    :title="__('Notes and changes')"
    x-data="{ open: false, write() { this.open = true; setTimeout(() => this.$refs.composer?.querySelector('textarea')?.focus(), 60); } }"
    x-on:aco-note-added.window="open = false"
>
    @can('update', $student)
        <x-slot:actions>
            <flux:button size="sm" icon="plus" x-show="! open" x-on:click="write()" data-test="note-new">{{ __('New note') }}</flux:button>
        </x-slot:actions>

        <form x-show="open" x-cloak x-ref="composer" wire:submit="addNote" class="space-y-2 rounded-lg border border-line bg-surface p-3">
            <flux:textarea wire:model="body" :aria-label="__('New note')" :placeholder="$student->consent_at ? __('e.g., complained about the left knee after squats; lower back cleared for light load') : __('e.g., prefers training in the morning; travels in July')" rows="2" data-test="note-body" />
            @unless ($student->consent_at)
                <p class="text-xs text-ink-subtle" data-test="note-consent-hint">{{ __('No health consent on record yet: leave injuries and health conditions out of the notes for now.') }}</p>
            @endunless
            <div class="flex justify-end gap-2">
                <flux:button size="sm" variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" size="sm" data-test="note-add">{{ __('Save note') }}</flux:button>
            </div>
        </form>
    @endcan

    @if ($this->entries->isEmpty())
        <p class="rounded-lg border border-dashed border-line-strong px-4 py-3 text-sm text-ink-subtle" data-test="student-timeline">{{ __('Nothing recorded yet.') }}</p>
    @else
        <ol class="space-y-5 rounded-lg border border-line bg-surface p-4" data-test="student-timeline">
            @foreach ($this->entries->groupBy(fn ($entry) => $entry['at']->toDateString()) as $day => $dayEntries)
                <li wire:key="timeline-day-{{ $day }}">
                    <div class="eyebrow">{{ App\Support\RelativeDay::heading($dayEntries->first()['at']) }}</div>
                    <x-aco.timeline icons class="mt-3">
                        @foreach ($dayEntries as $entry)
                            <x-aco.timeline-item
                                :icon="$entry['icon']"
                                :strong="$entry['note']"
                                :when="$entry['at']->format('H:i').($entry['author'] ? ' · '.$entry['author'] : '')"
                                wire:key="{{ $entry['key'] }}"
                            >
                                {{ $entry['text'] }}
                                @if ($entry['deletable'])
                                    <x-slot:actions>
                                        <x-aco.icon-button
                                            icon="trash"
                                            size="xs"
                                            :label="__('Delete note')"
                                            wire:click="deleteNote({{ $entry['id'] }})"
                                            wire:aco-confirm="{{ __('Delete this note?') }}"
                                            data-confirm-label="{{ __('Delete') }}"
                                        />
                                    </x-slot:actions>
                                @endif
                            </x-aco.timeline-item>
                        @endforeach
                    </x-aco.timeline>
                </li>
            @endforeach
        </ol>
    @endif
</x-aco.section>
