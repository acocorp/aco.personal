{{--
    Basic details of a program template, shared by "New schedule" (library) and
    "Edit details" (editor). The component provides $name, $description, $weeks and $tags.
--}}
<flux:input wire:model="name" :label="__('Name')" :placeholder="__('e.g., Hypertrophy · Beginner')" maxlength="120" required data-test="template-name" />

<flux:textarea wire:model="description" :label="__('Description')" :placeholder="__('e.g., Building a base for beginners.')" rows="2" maxlength="500" data-test="template-description" />

<flux:field>
    <flux:label>{{ __('Duration') }}</flux:label>
    <flux:description>{{ __('In weeks. Applying it to a student suggests this length.') }}</flux:description>
    <div class="flex items-center gap-2">
        <x-kronofit.stepper wire:model="weeks" :label="__('Weeks')" :min="1" :max="App\Models\ProgramTemplate::MAX_WEEKS" />
        <span class="text-sm text-ink-muted">{{ __('weeks') }}</span>
    </div>
    <flux:error name="weeks" />
</flux:field>

<flux:input wire:model="tags" :label="__('Tags')" :description="__('Separate with commas.')" :placeholder="__('e.g., hypertrophy, beginner, 4x a week')" data-test="template-tags" />
