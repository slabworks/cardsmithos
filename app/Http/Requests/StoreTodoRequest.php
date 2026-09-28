<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTodoRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:500'],
            ...self::scheduleRules(),
        ];
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function scheduleRules(): array
    {
        return [
            'due_on' => ['nullable', 'date'],
            'reminder_mode' => ['nullable', Rule::in(['none', 'on_date', 'days_before'])],
            'remind_on' => ['nullable', 'date', 'required_if:reminder_mode,on_date'],
            'remind_days_before' => ['nullable', 'integer', 'min:0', 'max:365', 'required_if:reminder_mode,days_before'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Write what needs doing.',
            'body.max' => 'Keep the to-do under 500 characters.',
            ...self::scheduleMessages(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function scheduleMessages(): array
    {
        return [
            'due_on.date' => 'Enter a valid due date.',
            'reminder_mode.in' => 'Choose a reminder option.',
            'remind_on.required_if' => 'Choose the day to send the email.',
            'remind_on.date' => 'Enter a valid reminder date.',
            'remind_days_before.required_if' => 'Say how many days before the due date.',
            'remind_days_before.integer' => 'Use a whole number of days.',
            'remind_days_before.min' => 'Use 0 or more days before the due date.',
            'remind_days_before.max' => 'Remind at most 365 days before the due date.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('reminder_mode') !== 'days_before' || $validator->errors()->has('due_on')) {
                    return;
                }

                if (blank($this->input('due_on'))) {
                    $validator->errors()->add('due_on', 'Set a due date to remind you before it.');
                }
            },
        ];
    }
}
