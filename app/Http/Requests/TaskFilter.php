<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TaskFilter extends FormRequest
{
    public function rules(): array
    {
        return ['q' => 'nullable|string|max:120', 'company' => 'nullable|integer', 'stage' => 'nullable|integer|min:1|max:12',
            'type' => 'nullable|in:STPD,FPD,Hotel,Flight,Rail,Roster', 'status' => 'nullable|in:pending,approved,rejected,awaiting_ticket,issued,complete,replaced',
            'from' => 'nullable|date_format:Y-m-d', 'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
            'page' => 'nullable|integer|min:1'];
    }
}
