<?php

namespace App\Jobs;

use App\Models\Booking;
use App\Models\Calendar;
use App\Services\Sms\SmsSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Сообщает клиенту по SMS, что его запись отменил администратор. */
final class NotifyClientOfCancellation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $phone, public readonly string $text) {}

    public static function about(Calendar $calendar, Booking $booking): self
    {
        $time = $booking->starts_at->setTimezone($calendar->timezone)->format('d.m в H:i');

        return new self($booking->phone, "Запись {$time} отменена. {$calendar->title()}. Другое время: {$calendar->publicUrl()}");
    }

    public function handle(SmsSender $sms): void
    {
        $sms->send($this->phone, $this->text);
    }
}
