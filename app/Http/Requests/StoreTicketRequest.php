<?php

namespace App\Http\Requests;

use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Ticket::class);
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'min:4', 'max:200'],
            'body' => ['required', 'string', 'min:5', 'max:10000'],
            'priority' => ['required', Rule::in(SlaPolicy::PRIORITIES)],
            'requester_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', User::ROLE_CUSTOMER)],
        ];
    }
}
