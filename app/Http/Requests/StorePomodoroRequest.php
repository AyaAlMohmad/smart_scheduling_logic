<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePomodoroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('user_id', $this->user()->id)],
            'action' => ['sometimes', Rule::in(['start', 'log'])],
            'study_session_id' => ['required_if:action,start', 'nullable', 'integer', Rule::exists('study_sessions', 'id')->where('user_id', $this->user()->id)],
            'cycle_id' => [Rule::requiredIf($this->filled('study_session_id') && $this->input('action') !== 'start'), 'nullable', 'uuid'],
            'duration_minutes' => ['required_unless:action,start', 'integer', 'min:1', 'max:180'],
        ];
    }
}
