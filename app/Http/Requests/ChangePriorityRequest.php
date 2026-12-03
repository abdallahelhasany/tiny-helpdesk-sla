<?php

namespace App\Http\Requests;

use App\Models\SlaPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangePriorityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage', $this->route('ticket'));
    }

    public function rules(): array
    {
        return ['priority' => ['required', Rule::in(SlaPolicy::PRIORITIES)]];
    }
}
