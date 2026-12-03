<?php

namespace App\Livewire\Forms;

use App\Concerns\StudentValidationRules;
use Livewire\Form;

class Student extends Form
{
    use StudentValidationRules;

    public string $name = '';

    public string $phone = '';

    public string $birthDate = '';

    public string $goal = '';

    /** @var list<string> */
    public array $goals = [];

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return $this->studentDetailsRules($this->goals);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->studentMessages();
    }
}
