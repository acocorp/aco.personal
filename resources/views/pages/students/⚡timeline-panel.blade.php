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
        // The consent may have changed in the health panel.
        $this->student->refresh();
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
            'consent_recorded' => $activity->getProperty('by_guardian') ? __('Health consent recorded, given by the legal guardian') : __('Health consent recorded'),
            'consent_revoked' => __('Health consent withdrawn'),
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

<x-kronofit.section :title="__('History')" :description="__('Notes about the student and what changed over time.')">
    @can('update', $student)
        <form wire:submit="addNote" class="space-y-2">
            <flux:textarea wire:model="body" :placeholder="$student->consent_at ? __('e.g., complained about the left knee after squats; lower back cleared for light load') : __('e.g., prefers training in the morning; travels in July')" rows="2" data-test="note-body" />
            @unless ($student->consent_at)
                <p class="text-xs text-ink-subtle" data-test="note-consent-hint">{{ __('No health consent on record yet: leave injuries and health conditions out of the notes for now.') }}</p>
            @endunless
            <div class="flex justify-end">
                <flux:button type="submit" size="sm" icon="plus" data-test="note-add">{{ __('Add note') }}</flux:button>
            </div>
        </form>
    @endcan

    @if ($this->entries->isEmpty())
        <p class="text-sm text-ink-subtle" data-test="student-timeline">{{ __('Nothing recorded yet.') }}</p>
    @else
        <x-kronofit.timeline class="pt-2" data-test="student-timeline">
            @foreach ($this->entries as $entry)
                <x-kronofit.timeline-item
                    :strong="$entry['note']"
                    :when="$entry['at']->format('d/m/Y H:i').($entry['author'] ? ' · '.$entry['author'] : '')"
                    wire:key="{{ $entry['key'] }}"
                >
                    {{ $entry['text'] }}
                    @if ($entry['deletable'])
                        <x-slot:actions>
                            <x-kronofit.icon-button
                                icon="trash"
                                size="xs"
                                :label="__('Delete note')"
                                wire:click="deleteNote({{ $entry['id'] }})"
                                wire:kf-confirm="{{ __('Delete this note?') }}"
                                data-confirm-label="{{ __('Delete') }}"
                            />
                        </x-slot:actions>
                    @endif
                </x-kronofit.timeline-item>
            @endforeach
        </x-kronofit.timeline>
    @endif
</x-kronofit.section>
