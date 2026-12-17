<?php

namespace App\Http\Requests;

use App\Policies\CompanyPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DirectoryRequest extends FormRequest
{
    public function authorize(CompanyPolicy $policy): bool
    {
        if (! $this->route('company')) {
            return (bool) $this->user()->can_create_company;
        }
        $policy->require($this->user(), (int) $this->route('company'), $this->routeIs('companies.*') ? 'admin' : 'maintain');

        return true;
    }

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

        return self::employeeRules((int) $this->route('company'), (int) $this->route('employee')) + ['active' => 'required|boolean'];
    }

    public static function employeeRules(int $company, int $employee = 0): array
    {
        return ['name' => 'required|string|max:120',
            'nik' => ['required', 'alpha_dash:ascii', 'max:60', Rule::unique('employees')->where('company_id', $company)->ignore($employee)],
            'branch' => 'required|string|max:80', 'grade' => 'required|string|max:80', 'position' => 'required|string|max:150',
            'organization' => 'required|string|max:150', 'phone' => ['required', 'regex:/^(?:\\+?62|0)8[0-9]{7,12}$/'],
            'poh' => 'nullable|string|max:100', 'accommodation' => 'nullable|string|max:100',
        ];
    }
}
