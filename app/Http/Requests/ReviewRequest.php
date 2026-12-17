<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewRequest extends FormRequest
{
    public function rules(): array
    {
        return ['decision' => $this->routeIs('reviewChange') ? 'required|in:approve,reject' : 'required|in:approve,reject,withdraw,fulfill', 'reason' => 'required_if:decision,reject,fulfill|nullable|string|max:1000'];
    }
}
