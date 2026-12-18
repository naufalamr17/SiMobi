<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Rules;
use App\Repositories\Trips;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TripService
{
    public function __construct(private Directory $directory, private Trips $trips, private CompanyPolicy $policy, private Rules $rules, private Itinerary $itinerary) {}

    public function index(User $user): array
    {
        $companies = $this->directory->memberships($user)->filter(fn (object $c) => $this->policy->allows($c, 'submit'));
        $trips = $this->trips->mine($user, $companies);

        return compact('companies', 'trips');
    }

    private function active(User $user, string $id): object
    {
        $company = $this->policy->require($user, $id, 'submit');
        $today = now($company->timezone)->toDateString();
        abort_unless($company->status === 'active' && (! $company->starts || $company->starts <= $today) && (! $company->ends || $company->ends >= $today), 403);

        return $company;
    }

    public function create(User $user, string $id, string $reason = 'PerDin'): string
    {
        $this->active($user, $id);

        return $this->directory->save('trips', ['user_id' => $user->id, 'company_id' => $id, 'reason' => $reason, 'payload' => json_encode(['reason' => $reason, 'people' => []])]);
    }

    public function owned(User $user, string $id, bool $lock = false): object
    {
        $trip = $this->trips->get($id, $lock);
        abort_unless($trip->user_id === $user->id, 403);
        $company = $this->policy->require($user, $trip->company_id, 'submit');
        if (! in_array('*', $company->branches, true) && $trip->status !== 'draft') {
            abort_if($this->trips->documents($id)->whereNotIn('branch', $company->branches)->isNotEmpty(), 403);
        }

        return $trip;
    }

    public function detail(User $user, string $id): array
    {
        $trip = $this->owned($user, $id);
        $company = $this->policy->require($user, $trip->company_id, 'submit');
        $documents = $this->trips->documents($id);
        $employees = $trip->status === 'draft' ? $this->directory->employees($company)->where('active', 1)->get(['nik', 'name', 'position', 'grade', 'branch', 'poh']) : [];

        return compact('trip', 'company', 'employees', 'documents');
    }

    public function save(User $user, string $id, array $data): array
    {
        return $this->directory->transaction(function () use ($user, $id, $data): array {
            $trip = $this->owned($user, $id, true);
            $this->active($user, $trip->company_id);
            abort_if($trip->status !== 'draft' || $trip->revision !== (int) $data['revision'], 409);
            $revision = $trip->revision + 1;
            $this->directory->edit($user, $trip->company_id, 'trips', $id, ['payload' => json_encode($data['payload'], JSON_THROW_ON_ERROR), 'revision' => $revision], 'Draft saved');

            return compact('revision');
        });
    }

    public function copy(User $user, string $sourceId, array $data): string
    {
        return $this->directory->transaction(function () use ($user, $sourceId, $data): string {
            $source = $this->owned($user, $sourceId, true);
            abort_unless($source->status === 'draft' && (int) $data['revision'] < $source->revision, 409);
            $copy = $this->create($user, $source->company_id);
            $payload = $data['payload'];
            foreach ($payload['people'] as $index => $person) {
                $payload['people'][$index] = $this->copyProof($sourceId, $copy, $person);
                foreach ($person['legs'] ?? [] as $legIndex => $leg) {
                    $payload['people'][$index]['legs'][$legIndex] = $this->copyProof($sourceId, $copy, $leg);
                }
            }
            $this->directory->save('trips', ['revision' => 1, 'payload' => json_encode($payload, JSON_THROW_ON_ERROR)], $copy);
            $this->directory->audit($source->company_id, $user, 'draft.copied', compact('sourceId', 'copy'));

            return $copy;
        });
    }

    private function copyProof(string $source, string $copy, array $item): array
    {
        if (isset($item['proof'])) {
            abort_unless(is_string($item['id'] ?? null) && Str::isUuid($item['proof']), 422);
            $proof = $this->trips->proof($source, $item['id'], $item['proof']);
            $item['proof'] = $this->directory->save('proofs', ['trip_id' => $copy, 'leg' => $proof->leg, 'path' => $proof->path, 'name' => $proof->name]);
        }

        return $item;
    }

    public function upload(User $user, string $id, string $leg, UploadedFile $file, bool $change = false): string
    {
        $trip = $this->owned($user, $id);
        $this->active($user, $trip->company_id);
        abort_unless($trip->status === ($change ? 'submitted' : 'draft'), 409);
        if ($change) {
            $permitted = false;
            foreach ($trip->payload['people'] as $person) {
                if (($trip->reason === 'Cuti Roster' && $person['id'] === $leg) || in_array($leg, array_column($person['legs'], 'id'), true)) {
                    $permitted = true;
                    break;
                }
            }
            abort_unless($permitted, 422);
        }
        $path = $file->store("companies/$trip->company_id/trips/$id", 'local') ?: abort(503);

        return $this->directory->save('proofs', ['trip_id' => $id, 'leg' => $leg, 'path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 240)]);
    }

    public function submit(User $user, string $id, array $data): array
    {
        return $this->directory->transaction(function () use ($user, $id, $data): array {
            $trip = $this->owned($user, $id, true);
            abort_unless($trip->revision === (int) $data['revision'], 409);
            if ($trip->status !== 'draft') {
                return ['receipt' => $id];
            }
            $this->directory->company($trip->company_id);
            $company = $this->active($user, $trip->company_id);
            $version = $this->rules->current($company);
            if (! $version) {
                throw ValidationException::withMessages(['company' => 'No published travel rules.']);
            }
            $result = $this->itinerary->calculate($trip, $company, $version);
            $confirmation = hash('sha256', json_encode([$id, $trip->revision, $version->id, $result]));
            if (($data['confirmation'] ?? null) !== $confirmation) {
                return ['confirmation' => $confirmation, 'total' => $result['total'], 'items' => collect($result['documents'])->map(fn (array $doc) => array_intersect_key($doc, array_flip(['type', 'traveler', 'amount'])))->all()];
            }
            $numbers = [];
            foreach ($result['documents'] as $document) {
                $type = $document['type'];
                if (in_array($type, ['STPD', 'FPD'], true)) {
                    $numbers[$type] ??= $this->trips->number($company, $version->settings, $type);
                }
                $key = $this->directory->save('documents', $document + ['trip_id' => $id]);
                app(NoticeService::class)->document($company->id, $key);
            }
            $this->directory->save('trips', [
                'status' => 'submitted', 'submitted_at' => now(), 'numbers' => json_encode($numbers), 'travel_rule_id' => $version->id,
                'planned' => $result['total'], 'destination' => $trip->payload['destination'], 'departure' => $trip->payload['start'], 'reason' => $trip->payload['reason'],
            ], $id);
            $this->directory->audit($company->id, $user, 'trip.submitted', compact('id', 'numbers'));

            return ['receipt' => $id];
        });
    }
}
