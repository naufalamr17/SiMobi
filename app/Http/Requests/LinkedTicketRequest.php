<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LinkedTicketRequest extends FormRequest
{
    public function rules(): array
    {
        return ['revision' => 'required|integer|min:1', 'kind' => 'required|in:return,replacement,revision',
            'reason' => 'required|string|max:500', 'quote' => 'required|integer|min:0|max:999999999999',
            'origin' => 'required|string|max:120', 'destination' => 'required|string|max:120', 'carrier' => 'required|string|max:120',
            'depart' => 'required|date_format:Y-m-d\\TH:i', 'arrive' => 'required|date_format:Y-m-d\\TH:i',
            'zone' => 'required|timezone', 'arrival_zone' => 'required|timezone',
            'proof' => 'required|file|mimes:pdf,png,jpg,jpeg|max:2048'];
    }
}
