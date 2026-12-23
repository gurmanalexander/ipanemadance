<?php

namespace App\Http\Controllers;

use App\Models\Calendar;
use App\Models\WebhookReceipt;
use App\Services\Webhooks\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Имитация внешней системы. Ведёт себя как настоящий получатель: проверяет подпись
 * и не обрабатывает одно событие дважды.
 */
final class WebhookSinkController extends Controller
{
    public function __invoke(Request $request, Calendar $calendar): JsonResponse
    {
        abort_unless((bool) config('booking.webhooks.sink_enabled'), 404);

        $isValid = WebhookSignature::isValid(
            (string) $request->header('X-Webhook-Signature'),
            $request->getContent(),
            (int) $request->header('X-Webhook-Timestamp'),
            $calendar->webhook_secret,
        );

        if (! $isValid) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        $isNew = WebhookReceipt::query()->insertOrIgnore([
            'event_id' => (string) $request->json('id'),
            'calendar_id' => $calendar->id,
            'payload' => $request->getContent(),
            'received_at' => now(),
        ]) === 1;

        return response()->json(['received' => true, 'duplicate' => ! $isNew]);
    }
}
