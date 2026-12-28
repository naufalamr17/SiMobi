<?php

namespace App\Http\Requests;

use App\Policies\CompanyPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleMatrixRequest extends FormRequest
{
    public function authorize(CompanyPolicy $policy): bool
    {
        $company = $policy->require($this->user(), $this->route('company'), 'admin');

        return in_array('*', $company->branches, true) && ! array_diff(CompanyPolicy::PERMISSIONS, $company->permissions);
    }

    public function rules(): array
    {
        return [
            'version' => 'required|string|size:64',
            'grants' => 'sometimes|array:Creator,Approver,Operations,User',
            'grants.*' => 'array|list',
            'grants.*.*' => ['string', Rule::in(CompanyPolicy::EDITABLE)],
        ];
    }
}
