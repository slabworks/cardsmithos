<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTodoRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['sometimes', 'required', 'string', 'max:500'],
            'completed' => ['sometimes', 'boolean'],
            ...StoreTodoRequest::scheduleRules(),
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
            'completed.boolean' => 'Choose whether the to-do is done.',
            ...StoreTodoRequest::scheduleMessages(),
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
