<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ActualConditionRequest extends FormRequest
{
    public function rules(): array
    {
        $idr = 'required|integer|min:0|max:999999999999';

        return [
            'revision' => 'required|integer|min:1', 'destination' => 'required|string|max:160',
            'start' => 'required|date_format:Y-m-d', 'end' => 'required|date_format:Y-m-d|after_or_equal:start',
            'transport' => $idr, 'hotel' => $idr, 'pocket' => $idr, 'meals' => $idr, 'reimbursement' => $idr, 'entertainment' => $idr,
            'hotel_name' => 'required_unless:hotel,0|nullable|string|max:150',
            'checkin' => 'required_unless:hotel,0|nullable|date_format:Y-m-d',
            'checkout' => 'required_unless:hotel,0|nullable|date_format:Y-m-d|after:checkin',
            'ticket_included' => 'sometimes|boolean', 'meal_included' => 'sometimes|boolean', 'remarks' => 'required|string|max:1000',
        ];
    }
}
