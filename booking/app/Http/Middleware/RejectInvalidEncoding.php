<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** PostgreSQL не примет текст в битой кодировке. Отвечаем 400, а не ошибкой сервера. */
final class RejectInvalidEncoding
{
    public function handle(Request $request, Closure $next): Response
    {
        $input = $request->input();

        array_walk_recursive($input, function (mixed $value, string|int $key): void {
            abort_if(! mb_check_encoding((string) $key, 'UTF-8') || (is_string($value) && ! mb_check_encoding($value, 'UTF-8')), 400);
        });

        return $next($request);
    }
}
