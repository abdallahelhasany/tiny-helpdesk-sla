<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reply', $this->route('ticket'))
            && (! $this->boolean('internal') || $this->user()->isStaff());
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:2', 'max:10000'],
            'internal' => ['sometimes', 'boolean'],
        ];
    }
}
