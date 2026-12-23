<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;

final class BookingRequest extends ContactRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:s\Z'],
            ...$this->nameRules(),
            ...($this->confirmsPhone() || $this->routeIs('booking.code') ? $this->phoneRules() : []),
            ...($this->confirmsPhone() && $this->routeIs('booking.store') ? $this->codeRules() : []),
        ];
    }

    /**
     * Вошедшему клиенту код не нужен. Но если код прислан, записываем именно на подтверждённый им номер:
     * в соседней вкладке мог войти другой человек.
     */
    public function confirmsPhone(): bool
    {
        return $this->user() === null || $this->filled('code');
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('starts_at')->toString())->utc();
    }
}
