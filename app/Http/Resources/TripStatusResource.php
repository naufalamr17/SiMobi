<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TripStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $trip = $this->resource['trip'];

        return ['company' => $this->resource['company']->code, 'id' => $trip->id, 'stage' => $trip->status, 'revision' => $trip->revision,
            'documents' => $this->resource['documents']->map(fn (object $doc) => ['id' => $doc->id, 'type' => $doc->type, 'status' => $doc->status, 'stage' => $doc->stage + 1, 'revision' => $doc->revision])->all()];
    }
}
