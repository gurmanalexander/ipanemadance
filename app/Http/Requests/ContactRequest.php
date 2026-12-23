<?php

namespace App\Http\Requests;

use App\Rules\PhoneNumber;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

/** Общие правила для форм, где человек называет себя и подтверждает телефон. */
abstract class ContactRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    protected function nameRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
        ];
    }

    /** @return array<string, list<mixed>> */
    protected function phoneRules(): array
    {
        return ['phone' => ['required', 'string', new PhoneNumber]];
    }

    /** @return array<string, list<mixed>> */
    protected function codeRules(): array
    {
        return ['code' => ['required', 'string', 'regex:/^\d{4,6}$/']];
    }

    public function phone(): string
    {
        return $this->phoneOf('phone');
    }

    public function phoneOf(string $field): string
    {
        return (string) Phone::normalize($this->string($field)->toString());
    }
}
