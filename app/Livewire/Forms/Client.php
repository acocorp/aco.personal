<?php

namespace App\Livewire\Forms;

use App\Concerns\ClientValidationRules;
use Illuminate\Support\Str;
use Livewire\Form;

class Client extends Form
{
    use ClientValidationRules;

    public string $name = '';

    public string $phone = '';

    public bool $whatsapp = true;

    public string $email = '';

    public string $birthDate = '';

    public string $goal = '';

    /** @var list<string> */
    public array $goals = [];

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return $this->clientDetailsRules($this->goals);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->clientMessages();
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public function rulesFor(array $fields): array
    {
        return array_filter($this->getRules(), fn (string $key) => in_array(Str::before($key, '.'), $fields, true), ARRAY_FILTER_USE_KEY);
    }
}
