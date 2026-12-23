<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Otp\OtpService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $otp = app(OtpService::class);

        return [
            ...parent::share($request),
            'app' => ['name' => config('app.name')],
            'user' => $user === null ? null : [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'phone' => $user->phone,
                'phone_label' => Phone::format($user->phone),
                'is_admin' => $user->isAdministrator(),
            ],
            'otp' => [
                'length' => $otp->codeLength(),
                'test_code' => $otp->isTestMode() ? OtpService::TEST_CODE : null,
            ],
            'notice' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
