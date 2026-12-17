<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangeRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->routeIs('changes.draft')) {
            return ['record_type' => 'required|in:employee,trip', 'record_id' => 'required|integer', 'revision' => 'required|integer', 'previous' => 'nullable|integer', 'version' => 'nullable|uuid', 'fields' => 'sometimes|array|max:3000', 'fields.*' => 'nullable|string|max:1000'];
        }
        $common = ['record_type' => 'required|in:employee,trip', 'record_id' => 'required|integer', 'revision' => 'required|integer|min:0', 'reason' => 'required|string|max:1000', 'previous' => 'nullable|integer'];
        if ($this->input('record_type') === 'employee') {
            return $common + [
                'proposed' => 'required|array:name,phone,poh,accommodation',
                'proposed.name' => 'sometimes|required|string|max:150', 'proposed.phone' => ['sometimes', 'required', 'regex:/^(?:\\+?62|0)8[0-9]{7,12}$/'],
                'proposed.poh' => 'nullable|string|max:100', 'proposed.accommodation' => 'nullable|string|max:100',
            ];
        }

        return $common + [
            'proposed' => 'required|array:purpose,destination,start,end,people', 'proposed.purpose' => 'sometimes|required|string|max:1000',
            'proposed.destination' => 'sometimes|required|string|max:160', 'proposed.start' => 'sometimes|required|date_format:Y-m-d',
            'proposed.end' => 'sometimes|required|date_format:Y-m-d', 'proposed.people' => 'sometimes|required|array',
        ];
    }
}
