<?php

namespace App\Http\Requests;

use App\Models\SlaPolicy;
use App\Support\BusinessCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SlaPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $policy = $this->route('policy');

        return $policy ? $this->user()->can('update', $policy) : $this->user()->can('create', SlaPolicy::class);
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'],
            'business_days' => ['required', 'array', 'min:1'],
            'business_days.*' => ['integer', 'between:1,7', 'distinct'],
            'day_start' => ['required', 'date_format:H:i'],
            'day_end' => ['required', 'date_format:H:i'],
            'warning_percent' => ['required', 'integer', 'between:1,99'],
            'is_default' => ['sometimes', 'boolean'],
        ];
        foreach (SlaPolicy::PRIORITIES as $priority) {
            $rules["targets.$priority.response_minutes"] = ['required', 'integer', 'min:1', 'max:43200'];
            $rules["targets.$priority.resolution_minutes"] = ['required', 'integer', 'min:1', 'max:432000'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['day_start', 'day_end'])) {
                return;
            }
            if (BusinessCalendar::minutesOfDay($this->input('day_end')) <= BusinessCalendar::minutesOfDay($this->input('day_start'))) {
                $validator->errors()->add('day_end', 'The working day must end after it starts.');
            }
            foreach (SlaPolicy::PRIORITIES as $priority) {
                $response = (int) $this->input("targets.$priority.response_minutes");
                $resolution = (int) $this->input("targets.$priority.resolution_minutes");
                if ($response > 0 && $resolution > 0 && $resolution < $response) {
                    $validator->errors()->add("targets.$priority.resolution_minutes", 'Resolution target cannot be shorter than the response target.');
                }
            }
        }];
    }
}
