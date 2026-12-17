<?php

namespace App\Http\Requests;

use App\Policies\CompanyPolicy;
use Illuminate\Foundation\Http\FormRequest;

class TemplateRequest extends FormRequest
{
    public function authorize(CompanyPolicy $policy): bool
    {
        $scope = $policy->require($this->user(), (int) $this->route('company'), 'admin');

        return $policy->allows($scope, 'override') && in_array('*', $scope->branches, true);
    }

    public function rules(): array
    {
        return ['stpd' => 'required|file|extensions:docx|max:5120', 'fpd' => 'required|file|extensions:xlsx|max:5120', 'reference' => 'required|string|max:200', 'approved' => 'accepted'];
    }
}
