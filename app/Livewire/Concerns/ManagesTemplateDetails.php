<?php

namespace App\Livewire\Concerns;

use App\Actions\ProfileTemplates\StudentTagName;
use App\Models\ProgramTemplate;

trait ManagesTemplateDetails
{
    public string $name = '';

    public string $description = '';

    public int $weeks = 8;

    public string $tags = '';

    protected function fillTemplateDetails(?ProgramTemplate $template = null): void
    {
        $this->name = (string) $template?->name;
        $this->description = (string) $template?->description;
        $this->weeks = $template->duration_weeks ?? 8;
        $this->tags = implode(', ', $template->tags ?? []);
        $this->resetValidation();
    }

    /**
     * @return array{name: string, description: string|null, duration_weeks: int, tags: list<string>}
     */
    protected function validatedTemplateDetails(): array
    {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'weeks' => ['required', 'integer', 'min:1', 'max:'.ProgramTemplate::MAX_WEEKS],
            'tags' => ['nullable', 'string', 'max:600'],
        ]);

        return [
            'name' => trim($this->name),
            'description' => blank($this->description) ? null : trim($this->description),
            'duration_weeks' => $this->weeks,
            'tags' => StudentTagName::parse($this->tags),
        ];
    }
}
