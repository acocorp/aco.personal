<x-workout.recap
    class="flex-1 px-4 pt-4 pb-6"
    :letter="$letter"
    :title="$workout->name ?: __('Workout :label', ['label' => $letter])"
    :eyebrow="now()->translatedFormat('l, d/m').' · '.($doneSets >= $totalSets ? __('workout done') : __('partial workout'))"
    :done="$doneSets"
    :total="$totalSets"
    :minutes="max(1, (int) $training->started_at->diffInMinutes(now()))"
    :volume="$sequence->volume()"
    :rows="App\Data\Recap::training($sequence, $this->last)"
    data-test="training-summary"
>
    <x-aco.section :title="__('How was the workout?')">
        <div class="grid grid-cols-5 gap-2" role="radiogroup" aria-label="{{ __('How was the workout?') }}">
            @foreach (App\Enums\SessionDifficulty::cases() as $level)
                <x-aco.filter-chip as="radio" size="lg" name="difficulty" value="{{ $level->value }}" wire:model="difficulty" wire:key="difficulty-{{ $level->value }}" class="flex-col gap-1 px-1 py-2.5">
                    <span class="headline text-2xl leading-none">{{ $level->value }}</span>
                    <span class="text-[11px] leading-tight font-medium">{{ $level->label() }}</span>
                </x-aco.filter-chip>
            @endforeach
        </div>
        <flux:textarea wire:model="feedback" :label="__('Note for :name', ['name' => $trainer])" :placeholder="__('Optional')" rows="3" maxlength="2000" data-test="training-feedback" />
    </x-aco.section>
</x-workout.recap>

<x-aco.dock>
    <flux:button wire:click="resume" class="min-h-14 shrink-0" data-test="training-resume">{{ __('Back') }}</flux:button>
    <flux:button variant="primary" icon="check" wire:click="save" class="min-h-14 flex-1 tracking-wide uppercase" data-test="training-save">{{ __('Log workout') }}</flux:button>
</x-aco.dock>
