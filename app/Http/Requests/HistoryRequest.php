<?php

namespace App\Http\Requests;

use App\Services\AdminHistory;
use Illuminate\Foundation\Http\FormRequest;

class HistoryRequest extends FormRequest
{
    public function authorize(AdminHistory $history): bool
    {
        $history->administrator($this->user(), $this->route('company'), $this->routeIs('history.undo'));

        return true;
    }

    public function rules(): array
    {
        return ['reason' => 'required|string|max:500'];
    }
}
