<?php

namespace App\Http\Requests;

use App\Services\Itinerary;
use Illuminate\Foundation\Http\FormRequest;

class TripRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getName()) {
            'changes.upload','trips.upload' => ['leg' => 'required|uuid', 'file' => 'required|file|mimes:jpg,jpeg,png,pdf|max:2048'],
            'trips.create' => ['company' => 'required|integer', 'reason' => 'sometimes|required|in:'.implode(',', Itinerary::REASONS)],
            'trips.copy','trips.save' => ['revision' => 'required|integer|min:0', 'payload' => 'present|array:reason,start,end,purpose,destination,people', 'payload.people' => 'present|array|max:50', 'payload.people.*' => 'array', 'payload.people.*.legs' => 'sometimes|array|max:30', 'payload.people.*.legs.*' => 'array'],
            default => ['revision' => 'required|integer|min:0', 'confirmation' => 'sometimes|string|size:64'],
        };
    }
}
