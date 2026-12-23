<?php

namespace App\Http\Controllers;

use App\Services\Health;
use Illuminate\Http\JsonResponse;

/** Для внешнего мониторинга: 200 — всё работает, 503 — что-то остановилось. */
final class HealthController extends Controller
{
    public function __invoke(Health $health): JsonResponse
    {
        $checks = $health->checks();

        return response()->json(
            array_map(fn (bool $ok) => $ok ? 'ok' : 'fail', $checks),
            in_array(false, $checks, true) ? 503 : 200,
        );
    }
}
