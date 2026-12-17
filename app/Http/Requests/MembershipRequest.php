<?php

namespace App\Http\Requests;

use App\Policies\CompanyPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MembershipRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => 'required|email|max:200', 'nik' => 'required|string|max:60', 'active' => 'required|boolean',
            'branches' => 'required|string|max:500', 'permissions' => 'sometimes|array',
            'permissions.*' => Rule::in(CompanyPolicy::PERMISSIONS), 'reason' => 'required|string|max:500',
        ];
    }
}
