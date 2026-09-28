<?php

use App\Enums\RestrictionSeverity;
use App\Enums\SessionStatus;
use App\Enums\StudentStatus;
use App\Enums\TeamRole;
use App\Models\Student;
use App\Models\StudentNote;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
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

    public function addNote(): void
    {
        Gate::authorize('update', $this->student);

        $this->validate(['body' => ['required', 'string', 'max:2000']]);

        $this->student->notes()->create([
            'author_id' => Auth::id(),
            'body' => trim($this->body),
        ]);

        $this->reset('body');
        unset($this->entries);
    }

    public function deleteNote(int $noteId): void
    {
        Gate::authorize('update', $this->student);

        $note = $this->student->notes()->findOrFail($noteId);

        abort_unless($this->canDeleteNote($note), 403);

        $note->delete();

        unset($this->entries);
    }

    #[On('student-history-changed')]
    public function refreshEntries(): void
    {
        unset($this->entries);
    }

    /**
     * Notes and logged events, newest first.
     *
     * @return Collection<int, array{key: string, at: \Illuminate\Support\Carbon, author: ?string, text: string, note: bool, deletable: bool, id: ?int}>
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
                'note' => true,
                'deletable' => $this->canDeleteNote($note),
                'id' => $note->id,
            ]);

        $events = Activity::query()->forSubject($this->student)->with('causer')->latest()->limit(self::LIMIT)->get()
            ->map(fn (Activity $activity) => [
                'key' => 'activity-'.$activity->id,
                'at' => $activity->created_at,
                'author' => $activity->causer instanceof User ? $activity->causer->name : null,
                'text' => $this->describe($activity),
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

    private function describe(Activity $activity): string
    {
        $target = (string) $activity->getProperty('target_name');
        $severity = RestrictionSeverity::tryFrom((string) $activity->getProperty('severity'))?->label();

        return match ($activity->event) {
            'created' => __('Student registered'),
            'updated' => $this->describeChanges($activity),
            'restriction_added' => __('Restriction added: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_updated' => __('Restriction updated: :target (:severity)', ['target' => $target, 'severity' => $severity]),
            'restriction_removed' => __('Restriction removed: :target', ['target' => $target]),
            'session_logged' => __('Workout logged: :workout (:status)', [
                'workout' => (string) $activity->getProperty('workout'),
                'status' => SessionStatus::tryFrom((string) $activity->getProperty('status'))?->label(),
            ]),
            'session_removed' => __('Logged workout removed: :workout of :date', [
                'workout' => (string) $activity->getProperty('workout'),
                'date' => Date::parse((string) $activity->getProperty('performed_on'))->format('d/m'),
            ]),
            default => '',
        };
    }

    private function describeChanges(Activity $activity): string
    {
        $changes = $activity->attribute_changes?->get('attributes', []) ?? [];

        return collect($changes)
            ->map(fn ($value, string $field) => match ($field) {
                'status' => __('Status changed to :status', ['status' => StudentStatus::tryFrom((string) $value)?->label()]),
                'personal_id' => __('Moved to :name', ['name' => User::find($value)?->name ?? __('another personal')]),
                default => null,
            })
            ->filter()
            ->implode(' · ');
    }
}; ?>

<flux:card class="space-y-5">
    <div>
        <flux:heading>{{ __('History') }}</flux:heading>
        <flux:text>{{ __('Notes about the student and what changed over time.') }}</flux:text>
    </div>

    @can('update', $student)
        <form wire:submit="addNote" class="space-y-2">
            <flux:textarea wire:model="body" :placeholder="__('e.g., complained about the left knee after squats; lower back cleared for light load')" rows="2" data-test="note-body" />
            <div class="flex justify-end">
                <flux:button type="submit" size="sm" icon="plus" data-test="note-add">{{ __('Add note') }}</flux:button>
            </div>
        </form>
    @endcan

    <ol class="space-y-4" data-test="student-timeline">
        @forelse ($this->entries as $entry)
            <li wire:key="{{ $entry['key'] }}" class="flex gap-3">
                <div @class([
                    'mt-1.5 size-2 shrink-0 rounded-full',
                    'bg-zinc-800 dark:bg-zinc-200' => $entry['note'],
                    'bg-zinc-300 dark:bg-zinc-600' => ! $entry['note'],
                ])></div>

                <div class="min-w-0 flex-1">
                    <flux:text class="text-xs">
                        {{ $entry['at']->format('d/m/Y H:i') }}@if ($entry['author']) · {{ $entry['author'] }}@endif
                    </flux:text>
                    <div @class(['whitespace-pre-line text-sm', 'text-zinc-500 dark:text-zinc-400' => ! $entry['note']])>{{ $entry['text'] }}</div>
                </div>

                @if ($entry['deletable'])
                    <flux:button
                        variant="ghost"
                        size="xs"
                        icon="trash"
                        wire:click="deleteNote({{ $entry['id'] }})"
                        wire:confirm="{{ __('Delete this note?') }}"
                        :aria-label="__('Delete note')"
                    />
                @endif
            </li>
        @empty
            <flux:text>{{ __('Nothing recorded yet.') }}</flux:text>
        @endforelse
    </ol>
</flux:card>
