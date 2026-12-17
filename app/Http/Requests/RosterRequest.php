<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RosterRequest extends FormRequest
{
    public function rules(): array
    {
        return ['period' => [$this->isMethod('post') ? 'required' : 'nullable', 'date_format:Y-m']] + match ($this->route()->getName()) {
            'roster.preview' => ['file' => 'required|file|mimes:xls,xlsx|max:2048'],
            'roster.import' => ['batch' => 'required|uuid'],
            'roster.match' => ['plan' => 'required|integer', 'actual' => 'required|integer'],
            default => [],
        };
    }
}
