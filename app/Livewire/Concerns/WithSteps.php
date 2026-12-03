<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait WithSteps
{
    #[Locked]
    public string $step = '';

    /**
     * @return array<string, list<string>>
     */
    abstract protected function steps(): array;

    public function mountWithSteps(): void
    {
        $this->step = (string) array_key_first($this->steps());
    }

    public function back(): void
    {
        $this->step = $this->stepAt(-1);
    }

    /**
     * @param  array<string, string>  $messages
     */
    protected function advance(array $messages = []): void
    {
        $this->form->validate($this->form->rulesFor($this->steps()[$this->step]), $messages);
        $this->step = $this->stepAt(1);
    }

    protected function backTo(ValidationException $e): void
    {
        $field = Str::of((string) array_key_first($e->errors()))->after('form.')->before('.')->toString();

        foreach ($this->steps() as $step => $fields) {
            if (in_array($field, $fields, true)) {
                $this->step = $step;

                return;
            }
        }
    }

    protected function stepNumber(): int
    {
        return (int) array_search($this->step, array_keys($this->steps()), true) + 1;
    }

    private function stepAt(int $by): string
    {
        $steps = array_keys($this->steps());
        $at = $this->stepNumber() - 1 + $by;

        return $steps[max(0, min(count($steps) - 1, $at))];
    }
}
