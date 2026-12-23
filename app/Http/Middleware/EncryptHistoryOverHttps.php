<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Шифрует историю браузера: после выхода кнопка «Назад» не покажет чужие записи.
 * Без HTTPS в браузере нет Web Crypto, и Inertia прервала бы любой переход, поэтому там шифрование выключено.
 */
final class EncryptHistoryOverHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::encryptHistory($request->isSecure());

        return $next($request);
    }
}
