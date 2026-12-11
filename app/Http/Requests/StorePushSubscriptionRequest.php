<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePushSubscriptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:1024', 'url:https', function (string $attribute, mixed $value, \Closure $fail): void {
                $host = strtolower(parse_url($value, PHP_URL_HOST) ?: '');
                $allowed = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'];
                if (! collect($allowed)->contains(fn (string $domain) => $host === $domain || str_ends_with($host, '.'.$domain)) || parse_url($value, PHP_URL_USER) || parse_url($value, PHP_URL_PORT)) {
                    $fail('عنوان خدمة الإشعارات غير مدعوم.');
                }
            }],
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/'],
            //
        ];
    }
}
