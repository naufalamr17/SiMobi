<?php

namespace App\Http\Requests;

use App\Policies\CompanyPolicy;
use App\Repositories\Rules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RuleRequest extends FormRequest
{
    public function authorize(CompanyPolicy $policy): bool
    {
        $policy->require($this->user(), (int) $this->route('company'), 'admin');

        return true;
    }

    public function rules(): array
    {
        $idr = 'required|integer|min:0|max:999999999999';

        return [
            'action' => 'required|in:preview,publish', 'reason' => 'required|string|max:500', 'effective' => 'required|date_format:Y-m-d',
            'region' => 'required|alpha_dash:ascii|max:12', 'prefix' => 'required|alpha_dash:ascii|max:15', 'sequence' => 'required|integer|min:1',
            'external' => 'required|in:blocked,fpd,both', 'threshold' => $idr, 'rates' => 'required|array|min:1|max:100',
            'rates.*' => 'array:grade,pocket,meal,roster,branch,poh', 'rates.*.grade' => 'required|string|max:80',
            'rates.*.branch' => 'required|string|max:80', 'rates.*.poh' => 'required|string|max:80',
            'rates.*.pocket' => $idr, 'rates.*.meal' => $idr, 'rates.*.roster' => $idr,
            'routes' => 'required|array:STPD,FPD,Flight,Rail,High', 'routes.*' => 'required|array|min:1|max:12',
            'routes.*.*' => ['required', 'integer', Rule::in(app(Rules::class)->team((int) $this->route('company'), 'approve')->keys()->all())],
            'backup' => 'required|email', 'digest' => 'required|date_format:H:i',
            'routes.STPD' => 'required', 'routes.FPD' => 'required', 'routes.Flight' => 'required', 'routes.Rail' => 'required', 'routes.High' => 'required',
        ];
    }
}
