<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

/**
 * A native date input shows the date in the browser's language (11/28/2026 in an
 * English Chrome), so dates are typed as dd/mm/aaaa in x-aco.date-input instead.
 */
it('types the date as dd/mm/aaaa and keeps the value bound as Y-m-d', function () {
    $html = Blade::render('<x-aco.date-input wire:model.live="startsOn" wire:key="start" :label="$label" min="2026-01-01" required data-test="start" />', ['label' => 'Starts on']);

    expect($html)
        ->toContain('x-modelable="value" wire:model.live="startsOn" wire:key="start"')
        ->toContain('type="text"')
        ->toContain('x-mask="99/99/9999"')
        ->toContain('data-test="start"')
        ->toContain('name="startsOn"')
        ->toContain('min="2026-01-01"')
        ->toContain('Starts on');
});

it('leaves no native date or time input in the interface', function () {
    $native = collect(File::allFiles(resource_path('views')))
        ->filter(fn (SplFileInfo $file) => preg_match('/type="(date|time|datetime-local)"/', file_get_contents($file->getPathname())))
        ->map(fn (SplFileInfo $file) => str_replace(resource_path('views').'/', '', $file->getPathname()))
        ->values()
        ->all();

    expect($native)->toBe(['components/aco/date-input.blade.php']);
});
