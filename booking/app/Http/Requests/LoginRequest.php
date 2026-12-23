<?php

namespace App\Http\Requests;

final class LoginRequest extends ContactRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...$this->phoneRules(),
            ...($this->routeIs('login.store') ? $this->codeRules() : []),
        ];
    }
}
