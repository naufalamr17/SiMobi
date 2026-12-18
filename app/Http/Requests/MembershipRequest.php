<?php

namespace App\Http\Requests;

use App\Policies\CompanyPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MembershipRequest extends FormRequest
{
    public function authorize(CompanyPolicy $policy): bool
    {
        $company = $policy->require($this->user(), (int) $this->route('company'), 'admin');

        return in_array('*', $company->branches, true);
    }

    public function rules(): array
    {
        return [
            'email' => 'required|email|max:200', 'nik' => 'required|string|max:60', 'active' => 'required|boolean',
            'role' => ['sometimes', Rule::in([...array_keys(CompanyPolicy::ROLES), 'Custom'])],
            'password' => 'nullable|string|min:12|max:72|confirmed',
            'branches' => 'required|string|max:500', 'permissions' => 'sometimes|array',
            'permissions.*' => Rule::in(CompanyPolicy::PERMISSIONS), 'reason' => 'required|string|max:500',
        ];
    }
}
