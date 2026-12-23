<?php

namespace App\Http\Requests;

final class RegistrationRequest extends ContactRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...$this->nameRules(),
            ...$this->phoneRules(),
            'business_name' => ['nullable', 'string', 'max:80'],
            'timezone' => ['nullable', 'string'],
            ...($this->routeIs('register.store') ? $this->codeRules() : []),
        ];
    }

    /** Пояс берём из браузера. Если он прислал неизвестное значение, это не повод прерывать регистрацию. */
    public function timezone(): string
    {
        $timezone = $this->string('timezone')->toString();

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Europe/Moscow';
    }
}
