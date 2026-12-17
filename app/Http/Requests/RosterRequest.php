<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RosterRequest extends FormRequest
{
    public function rules(): array
    {
        return ['period' => [$this->isMethod('post') ? 'required' : 'nullable', 'date_format:Y-m']] + match ($this->route()->getName()) {
            'roster.cost' => ['actual' => 'required|integer', 'direction' => 'required|in:Roster,Onsite', 'reason' => 'required|string|max:500', 'ticket' => 'nullable|integer|prohibited_unless:direction,Onsite', 'amount' => 'required_without:ticket|prohibits:ticket|integer|min:0|max:999999999999', 'departure' => 'required_without:ticket|prohibits:ticket|date_format:Y-m-d'],
            'roster.preview' => ['file' => 'required|file|mimes:xls,xlsx|max:2048'],
            'roster.import' => ['batch' => 'required|uuid'],
            'roster.match' => ['plan' => 'required|integer', 'actual' => 'required|integer'],
            default => [],
        };
    }
}
