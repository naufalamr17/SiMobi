<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DirectoryRequest extends FormRequest
{
    public function rules(): array
    {
        $base = ['name' => 'required|string|max:120'];
        if ($this->routeIs('companies.*')) {
            return $base + [
                'code' => $this->route('company') ? 'prohibited' : 'required|alpha_num:ascii|max:15|unique:companies',
                'legal_name' => 'required|string|max:200', 'timezone' => 'required|timezone',
                'starts' => 'nullable|date', 'ends' => 'nullable|date|after_or_equal:starts', 'logo' => 'nullable|image|max:2048',
            ];
        }

        return $base + [
            'nik' => ['required', 'alpha_dash:ascii', 'max:60', Rule::unique('employees')->where('company_id', $this->route('company'))->ignore((int) $this->route('employee'))],
            'branch' => 'required|string|max:80', 'grade' => 'required|string|max:80', 'position' => 'required|string|max:150',
            'organization' => 'required|string|max:150', 'phone' => ['required', 'regex:/^(?:\\+?62|0)8[0-9]{7,12}$/'],
            'poh' => 'nullable|string|max:100', 'accommodation' => 'nullable|string|max:100', 'active' => 'required|boolean',
        ];
    }
}
