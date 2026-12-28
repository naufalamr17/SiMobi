<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DecisionRequest extends FormRequest
{
    public function rules(): array
    {
        $rules = ['revision' => 'required|integer|min:1', 'decision' => $this->routeIs('ticketDecision') ? 'required|in:approve,reject' : 'required|in:approve,approve_final,reject,issue,actual', 'remarks' => 'required_if:decision,reject,approve_final|nullable|string|max:1000', 'detail' => 'required_if:decision,reject|nullable|string|max:1000'];

        return $rules + match ($this->input('decision')) {
            'issue' => ['ticket' => 'required|file|mimes:pdf,jpg,jpeg,png|max:2048'],
            'actual' => ['price' => 'required|integer|min:0|max:999999999999', 'depart' => 'required|date', 'arrive' => 'required|date|after:depart', 'origin' => 'required|string|max:120', 'destination' => 'required|string|max:120', 'carrier' => 'required|string|max:120', 'condition' => 'required|string|max:120'],
            default => [],
        };
    }
}
