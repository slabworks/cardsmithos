<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTreatmentWorksheetRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:0'],
            'finish' => ['required', 'string', 'max:100'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'products' => ['present', 'array', 'list', 'max:10'],
            'products.*' => ['required', 'string', 'distinct', 'max:150'],
            'steps' => ['present', 'array', 'list', 'max:100'],
            'steps.*' => ['array:id,name,variant,details,tempUnit,note,reminder,readings,unexpected'],
            'steps.*.tempUnit' => ['sometimes', 'required', 'in:C,F'],
            'steps.*.id' => ['sometimes', 'uuid', 'distinct'],
            'steps.*.unexpected' => ['nullable', 'string', 'max:2000'],
            'steps.*.readings' => ['sometimes', 'array', 'list', 'max:100'],
            'steps.*.readings.*' => ['array:phase,time,weight,temp,tempUnit,rh'],
            'steps.*.readings.*.phase' => ['required', 'in:start,intermediate,finish'],
            'steps.*.readings.*.time' => ['required', 'date_format:Y-m-d\TH:i'],
            'steps.*.readings.*.weight' => ['required', 'numeric', 'gt:0'],
            'steps.*.readings.*.temp' => ['nullable', 'numeric'],
            'steps.*.readings.*.tempUnit' => ['sometimes', 'required', 'in:C,F'],
            'steps.*.readings.*.rh' => ['nullable', 'numeric', 'between:0,100'],
            'steps.*.name' => ['required', 'string', 'max:150'],
            'steps.*.variant' => ['nullable', 'string', 'max:150'],
            'steps.*.details' => ['sometimes', 'array:temp,hours,cycles,ver,rh,product,passes'],
            'steps.*.details.*' => ['nullable', 'string', 'max:150'],
            'steps.*.note' => ['nullable', 'string', 'max:10000'],
            'steps.*.reminder' => ['nullable', 'integer', 'between:0,43200'],
        ];
    }
}
