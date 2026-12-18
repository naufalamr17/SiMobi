<?php

namespace App\Http\Requests;

use App\Services\ReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->routeIs('dashboard')) {
            return ['period' => 'nullable|date_format:Y-m', 'company' => 'sometimes|integer', 'source' => 'sometimes|in:simobi,legacy'];
        }
        if ($this->isMethod('get')) {
            return ['period' => 'nullable|date_format:Y-m', 'combined' => 'sometimes|boolean'];
        }

        return ['period' => 'required|date_format:Y-m', 'category' => ['required', Rule::in(ReportService::CATEGORIES)],
            'count' => 'required|integer|min:0|max:1000000', 'amount' => 'required|integer|min:0|max:999999999999', 'reason' => 'required|string|max:500', 'void' => 'sometimes|boolean'];
    }
}
