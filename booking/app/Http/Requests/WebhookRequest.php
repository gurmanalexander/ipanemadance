<?php

namespace App\Http\Requests;

use App\Enums\WebhookMode;
use App\Services\Webhooks\UnsafeUrl;
use App\Services\Webhooks\UrlGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class WebhookRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $modes = Rule::enum(WebhookMode::class);

        return [
            'mode' => ['required', config('booking.webhooks.sink_enabled') ? $modes : $modes->except(WebhookMode::Test)],
            'url' => ['nullable', 'required_if:mode,custom', 'string', 'max:2048'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(UrlGuard $guard): array
    {
        return [function (Validator $validator) use ($guard): void {
            if ($validator->errors()->isNotEmpty() || $this->input('mode') !== WebhookMode::Custom->value) {
                return;
            }

            try {
                $guard->inspect($this->string('url')->toString());
            } catch (UnsafeUrl $e) {
                $validator->errors()->add('url', $e->getMessage());
            }
        }];
    }
}
