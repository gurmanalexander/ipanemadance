<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\WebhookRequest;
use App\Jobs\DeliverWebhook;
use App\Models\Calendar;
use App\Models\WebhookDelivery;
use App\Models\WebhookReceipt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class WebhookController extends Controller
{
    public function edit(Request $request): Response
    {
        $calendar = $this->calendar($request);

        return Inertia::render('admin/Webhook', [
            'settings' => [
                'mode' => $calendar->webhook_mode->value,
                'url' => $calendar->webhook_url,
                'secret' => $calendar->webhook_secret,
                'test_available' => (bool) config('booking.webhooks.sink_enabled'),
            ],
            'max_attempts' => count(config('booking.webhooks.backoff_minutes')) + 1,
            'deliveries' => function () use ($calendar) {
                $page = $calendar->deliveries()->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
                $first = WebhookDelivery::query()
                    ->whereIn('booking_id', $page->pluck('booking_id'))
                    ->where('status', DeliveryStatus::Pending)
                    ->orderByDesc('id')
                    ->pluck('id', 'booking_id');
                $received = WebhookReceipt::query()->whereIn('event_id', $page->pluck('id'))->pluck('event_id')->flip();

                return $page->through(fn (WebhookDelivery $delivery) => [
                    'id' => $delivery->id,
                    'event' => $delivery->event->value,
                    'status' => $delivery->status->value,
                    'attempts' => $delivery->attempts,
                    'response_status' => $delivery->response_status,
                    'error' => $delivery->error,
                    'created_at' => $delivery->created_at->toIso8601ZuluString(),
                    'next_attempt_at' => $delivery->next_attempt_at?->toIso8601ZuluString(),
                    'payload' => $delivery->payload,
                    'waits_for_previous' => $delivery->status === DeliveryStatus::Pending && $first[$delivery->booking_id] !== $delivery->id,
                    'received_by_test_system' => $received->has($delivery->id),
                ]);
            },
        ]);
    }

    public function update(WebhookRequest $request): RedirectResponse
    {
        $mode = WebhookMode::from($request->validated('mode'));

        $this->calendar($request)->update([
            'webhook_mode' => $mode,
            // Адрес сохраняем и при выключении: не придётся вводить заново.
            ...($mode === WebhookMode::Custom ? ['webhook_url' => $request->validated('url')] : []),
        ]);

        return back()->with('success', 'Настройки интеграции сохранены.');
    }

    public function rotateSecret(Request $request): RedirectResponse
    {
        $this->calendar($request)->update(['webhook_secret' => Str::random(40)]);

        return back()->with('success', 'Ключ обновлён. Замените его во внешней системе.');
    }

    public function retry(Request $request, string $delivery): RedirectResponse
    {
        /** @var WebhookDelivery $model */
        $model = $this->calendar($request)->deliveries()->findOrFail($delivery);

        // Пока попытка идёт, ошибки у события нет. Второй запрос в это время отправил бы событие дважды.
        $restarted = WebhookDelivery::query()
            ->whereKey($model->id)
            ->where(fn (Builder $query) => $query
                ->where('status', DeliveryStatus::Failed)
                ->orWhere(fn (Builder $query) => $query->where('status', DeliveryStatus::Pending)->whereNotNull('error')))
            ->update($again = ['status' => DeliveryStatus::Pending, 'attempts' => 0, 'next_attempt_at' => now(), 'error' => null, 'response_status' => null]);

        if ($restarted === 1) {
            // Отмена могла уйти раньше. Повторяем и её, иначе последним придёт создание и запись «оживёт».
            WebhookDelivery::query()
                ->where('booking_id', $model->booking_id)
                ->where('id', '>', $model->id)
                ->where('status', '!=', DeliveryStatus::Pending)
                ->update($again);

            DeliverWebhook::dispatch($model->id);
        }

        return back()->with('success', 'Отправляем ещё раз.');
    }

    private function calendar(Request $request): Calendar
    {
        /** @var Calendar */
        return $request->user()?->calendar;
    }
}
