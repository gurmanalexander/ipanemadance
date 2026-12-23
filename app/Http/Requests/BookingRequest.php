<?php

namespace App\Http\Requests;

use App\Services\Otp\VerifiedPhone;
use Carbon\CarbonImmutable;

final class BookingRequest extends ContactRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'starts_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:s\Z'],
            ...$this->nameRules(),
            'account' => ['nullable', 'string'],
            ...($this->confirmsPhone() || $this->routeIs('booking.code') ? $this->phoneRules() : []),
            ...($this->confirmsPhone() && $this->routeIs('booking.store') && ! $this->phoneIsVerified() ? $this->codeRules() : []),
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

    /** Номер уже подтверждён при входе в этой же сессии. */
    public function phoneIsVerified(): bool
    {
        return ! $this->filled('code') && $this->user() === null && $this->phone() !== '' && $this->phone() === VerifiedPhone::get($this);
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('starts_at')->toString())->utc();
    }
}
