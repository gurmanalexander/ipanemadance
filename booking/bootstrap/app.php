<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware\EncryptHistory;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
            HandleInertiaRequests::class,
            EncryptHistory::class,
        ]);
        $middleware->validateCsrfTokens(except: ['webhook-sink/*']);
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
        $middleware->redirectUsersTo(function (Request $request) {
            /** @var User|null $user */
            $user = $request->user();

            return route($user?->isAdministrator() ? 'admin.bookings' : 'my.bookings');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if ($request->is('webhook-sink/*')) {
                return $response;
            }

            if (in_array($status, [419, 429], true) && ! $request->isMethod('GET')) {
                return back()->with('error', $status === 419
                    ? 'Страница устарела. Повторите действие.'
                    : 'Слишком много запросов. Подождите минуту и попробуйте снова.');
            }

            if (in_array($status, [403, 404, 429], true) || (in_array($status, [500, 503], true) && ! config('app.debug'))) {
                return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            }

            return $response;
        });
    })->create();
