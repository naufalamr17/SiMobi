<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Changes;
use App\Repositories\Directory;
use App\Repositories\Notices;
use App\Repositories\Rules;
use App\Repositories\Trips;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChangeService
{
    public function __construct(private Changes $changes, private Directory $directory, private CompanyPolicy $policy, private Trips $trips, private Itinerary $itinerary, private Rules $rules, private TravelCorrections $corrections) {}

    public function listing(User $user, bool $review = false, ?string $company = null): array
    {
        $scopes = $this->directory->memberships($user);
        if ($company) {
            $scopes = $scopes->only($company);
        }
        $items = $this->changes->list($scopes, $review ? null : $user)->filter(function (object $item) use ($user, $review, $scopes): bool {
            if ($review) {
                return $this->eligible($user, $item, $scopes[$item->company_id]);
            }

            $scope = $scopes[$item->company_id];

            return $this->policy->allows($scope, 'submit') && (! $item->employee_id || $scope->employee_id === $item->employee_id) && $this->inScope($scope, $item->employee_id, $item->trip_id);
        })->each(function (object $item): void {
            if ($item->trip_id && in_array($item->status, ['fulfillment', 'fulfilled', 'needs_revision'], true)) {
                $item->corrections = $this->changes->corrections($item);
            }
            $item->original = decrypt($item->original);
            $item->proposed = decrypt($item->proposed);
            if (in_array($item->status, ['rejected', 'needs_revision'], true)) {
                $item->source = $item->employee_id ? $this->changes->employee($item->employee_id) : $this->trips->get($item->trip_id);
            }
        });

        return compact('items', 'scopes', 'review');
    }

    private function eligible(User $user, object $item, object $company): bool
    {
        if ($item->user_id === $user->id) {
            return false;
        }

        if ($item->status === 'fulfillment') {
            return $this->policy->allows($company, 'issue') && $this->inScope($company, $item->employee_id, $item->trip_id);
        }

        return $this->changes->reviewers($company->id, $item->user_id, $item->employee_id, $item->trip_id)->contains($user->id);
    }

    private function inScope(object $company, ?string $employee, ?string $trip): bool
    {
        return in_array('*', $company->branches, true) || ! array_diff($this->changes->branches($employee, $trip), $company->branches);
    }

    public function profiles(User $user): array
    {
        $profiles = [];
        foreach ($this->directory->memberships($user) as $scope) {
            if ($this->policy->allows($scope, 'submit')) {
                $profiles[$scope->code] = $this->changes->employee($scope->employee_id);
            }
        }

        return $profiles;
    }

    private function draftKey(User $user, array $data): string
    {
        return implode(':', ['correction', $user->id, $data['record_type'], $data['record_id'], $data['revision'], $data['previous'] ?? 0]);
    }

    public function draft(User $user, array $data): array
    {
        $employee = $data['record_type'] === 'employee';
        $id = $data['record_id'];
        $source = $employee ? $this->changes->employee($id) : $this->trips->get($id);
        $company = $this->policy->require($user, $source->company_id, 'submit');
        abort_unless($employee ? $company->employee_id === $id : ($source->user_id === $user->id && $source->status === 'submitted'), 403);
        abort_unless($this->inScope($company, $employee ? $id : null, $employee ? null : $id), 403);
        abort_unless($source->revision === (int) $data['revision'], 409);
        $key = $this->draftKey($user, $data);

        return Cache::lock($key.':lock', 10)->block(3, function () use ($data, $key): array {
            $cached = Cache::get($key);
            $draft = $cached ? decrypt($cached) : ['version' => null, 'fields' => []];
            if (! isset($data['fields'])) {
                return $draft;
            }
            abort_unless($draft['version'] === ($data['version'] ?? null), 409);
            $fields = array_filter($data['fields'], fn (string $name): bool => $name === 'reason' || str_starts_with($name, 'proposed['), ARRAY_FILTER_USE_KEY);
            $version = (string) Str::uuid();
            Cache::put($key, encrypt(compact('version', 'fields')), now()->addDay());

            return compact('version');
        });
    }

    public function evidence(User $user, string $id, string $proof): StreamedResponse
    {
        $item = $this->changes->find($id);
        $scope = $this->directory->memberships($user)->get($item->company_id);
        abort_unless($scope && $item->trip_id && $this->inScope($scope, null, $item->trip_id), 404);
        $owner = $item->user_id === $user->id && $this->policy->allows($scope, 'submit');
        abort_unless($owner || (in_array($item->status, ['pending', 'fulfillment'], true) && $this->eligible($user, $item, $scope)), 404);
        $original = decrypt($item->original);
        $proposed = decrypt($item->proposed);
        foreach (Arr::dot($proposed) as $field => $value) {
            if (! preg_match('/^(people\.\d+(?:\.legs\.\d+)?)\.proof$/D', $field, $match) || $value !== $proof || $value === Arr::get($original, $field)) {
                continue;
            }
            $reference = Arr::get($proposed, $match[1].'.id');
            $file = $this->trips->proof($item->trip_id, $reference, $proof);
            abort_unless(Storage::disk('local')->exists($file->path), 404);
            $this->directory->audit($scope->id, $user, 'change.evidence', compact('id', 'proof'));

            return Storage::disk('local')->download($file->path, "$scope->code-change-$id-$proof.".pathinfo($file->path, PATHINFO_EXTENSION));
        }
        abort(404);
    }

    public function propose(User $user, array $data): array
    {
        return $this->directory->transaction(function () use ($user, $data): array {
            $employee = $data['record_type'] === 'employee';
            $id = $data['record_id'];
            $column = $employee ? 'employee_id' : 'trip_id';
            $source = $employee ? $this->changes->employee($id, true) : $this->trips->get($id, true);
            $scope = $this->policy->require($user, $source->company_id, 'submit');
            abort_unless($employee ? $scope->employee_id === $id : ($source->user_id === $user->id && $source->status === 'submitted'), 403);
            abort_unless($this->inScope($scope, $employee ? $id : null, $employee ? null : $id), 403);
            $current = $employee ? (array) $source : $source->payload;
            $proposed = $data['proposed'];
            if (isset($proposed['people'])) {
                $proposed['people'] = $this->travelers($current['people'], $proposed['people']);
                if ($proposed['people'] === $current['people']) {
                    unset($proposed['people']);
                }
            }
            if (isset($proposed['phone'])) {
                $proposed['phone'] = DirectoryService::phone($proposed['phone']);
            }
            $proposed = array_filter($proposed, fn ($value, $key) => $value !== ($current[$key] ?? null), ARRAY_FILTER_USE_BOTH);
            $pending = $this->changes->pending($column, $id);
            if ($pending) {
                abort_unless($pending->user_id === $user->id && decrypt($pending->proposed) === $proposed, 409);

                return ['id' => $pending->id, 'status' => $pending->status];
            }
            abort_unless($source->revision === (int) $data['revision'], 409);
            if (! $proposed) {
                throw ValidationException::withMessages(['proposed' => 'Change at least one field.']);
            }
            if (! $employee) {
                $this->reprice($source, $scope, $proposed);
            }
            if (isset($data['previous'])) {
                $previous = $this->changes->find($data['previous']);
                abort_unless($previous->user_id === $user->id && $id === $previous->$column && in_array($previous->status, ['rejected', 'needs_revision'], true), 403);
            }
            $missing = $this->changes->reviewers($scope->id, $user->id, $employee ? $id : null, $employee ? null : $id)->isEmpty();
            $key = $this->directory->save('change_requests', [
                $column => $id, 'company_id' => $scope->id, 'user_id' => $user->id, 'reason' => $data['reason'], 'revision' => $source->revision,
                'original' => encrypt(array_intersect_key($current, $proposed)), 'proposed' => encrypt($proposed), 'unassigned' => $missing, 'previous' => $data['previous'] ?? null,
            ]);
            app(NoticeService::class)->review($scope, $key);
            $this->directory->audit($scope->id, $user, 'change.requested', compact('key', 'id', 'missing'));

            Cache::forget($this->draftKey($user, $data));

            return ['id' => $key, 'status' => 'pending'];
        });
    }

    private function travelers(array $original, array $proposed): array
    {
        $editable = ['name', 'organization', 'phone', 'none', 'pocket', 'meals', 'advance', 'transport', 'rental', 'hotel', 'lodging', 'hotel_price', 'checkin', 'checkout', 'leave', 'proof'];
        $legFields = ['origin', 'destination', 'carrier', 'depart', 'arrive', 'zone', 'arrival_zone', 'gender', 'service', 'quote', 'remarks', 'proof', 'reuse_leave'];
        $updated = $original;
        foreach ($proposed as $index => $person) {
            abort_unless(is_array($person) && isset($original[$index]) && ($person['id'] ?? null) === $original[$index]['id'], 422);
            $before = $original[$index];
            foreach (Arr::dot($person) as $path => $value) {
                $path = (string) $path;
                $old = Arr::get($before, $path);
                if ($value === $old || (is_scalar($old) && is_string($value) && (is_bool($old) ? (string) (int) $old : (string) $old) === $value)) {
                    continue;
                }
                $field = $path;
                if (preg_match('/^legs\.([0-9]+)\.([a-z_]+)$/D', $path, $match)) {
                    $field = $match[2];
                    $allowed = isset($before['legs'][$match[1]]) && in_array($field, $legFields, true);
                } else {
                    $allowed = in_array($field, $editable, true) && ! ($before['type'] === 'Employee' && in_array($field, ['name', 'organization'], true));
                }
                if (! $allowed || (! is_scalar($value) && $value !== null)) {
                    throw ValidationException::withMessages(["proposed.people.$index.$path" => 'This field cannot be changed.']);
                }
                if ($field === 'proof') {
                    abort_unless(Str::isUuid($value), 422);
                    if ($path !== 'proof' && ! empty($before['legs'][$match[1]]['reuse_leave'])) {
                        $updated[$index]['legs'][$match[1]]['reuse_leave'] = false;
                    }
                }
                Arr::set($updated[$index], $path, $value);
            }
        }

        return $updated;
    }

    private function affected(object $document, array $before, array $after): bool
    {
        $fields = $document->leg ? ['start', 'end', 'destination'] : ['start', 'end', 'destination', 'purpose'];
        foreach ($fields as $field) {
            if ($before[$field] !== $after[$field]) {
                return true;
            }
        }
        $index = array_search($document->participant, array_column($before['people'], 'id'), true);
        $original = $before['people'][$index];
        $changed = $after['people'][$index];
        foreach (['name', 'organization', 'phone'] as $field) {
            if (($original[$field] ?? null) !== ($changed[$field] ?? null)) {
                return true;
            }
        }
        if ($document->leg) {
            $leg = array_search($document->leg, array_column($original['legs'], 'id'), true);

            return $original['legs'][$leg] !== $changed['legs'][$leg] || (! empty($original['legs'][$leg]['reuse_leave']) && ($original['proof'] ?? null) !== ($changed['proof'] ?? null));
        }

        return $document->type !== 'STPD' && Arr::except($original, 'legs') !== Arr::except($changed, 'legs');
    }

    private function reprice(object $source, object $company, array $changes): array
    {
        $trip = clone $source;
        $trip->payload = array_replace($source->payload, $changes);
        $version = $this->rules->current($company);
        abort_unless($version, 409);
        $result = $this->itinerary->calculate($trip, $company, $version);
        $existing = $this->corrections->current($trip->id);
        $result['total'] = $source->planned;
        if ($existing->count() !== count($result['documents'])) {
            throw ValidationException::withMessages(['people' => 'Keep the existing travelers and legs.']);
        }
        foreach ($result['documents'] as $index => $new) {
            $doc = $existing[$index];
            foreach (['type', 'participant', 'leg', 'branch'] as $key) {
                abort_unless($new[$key] === $doc->$key, 422);
            }
            if (! $this->affected($doc, $source->payload, $trip->payload)) {
                unset($result['documents'][$index]);

                continue;
            }
            if (in_array($doc->status, ['replaced', 'rejected'], true)) {
                throw ValidationException::withMessages(['people' => 'Use the linked ticket revision for a rejected or replaced booking.']);
            }
            $result['total'] += $this->corrections->planned($new) - $this->corrections->planned((array) $doc);
        }

        return [$trip, $version, $result, $existing];
    }

    public function decide(User $user, string $id, array $data): array
    {
        return $this->directory->transaction(function () use ($user, $id, $data): array {
            $item = $this->changes->find($id, true);
            $scope = $this->directory->memberships($user)->get($item->company_id);
            abort_unless($scope, 403);
            $decision = $data['decision'];
            abort_unless($item->status === ($decision === 'fulfill' ? 'fulfillment' : 'pending'), 409);
            if ($decision === 'withdraw') {
                abort_unless($item->user_id === $user->id, 403);
                $status = 'withdrawn';
            } else {
                abort_unless($this->eligible($user, $item, $scope), 403);
                $status = $decision === 'fulfill' ? $this->corrections->finish($item) : $this->apply($item, $decision);
            }
            $this->directory->save('change_requests', ['status' => $status, 'reviewer' => $user->id, 'explanation' => $data['reason'] ?? null], $id);
            app(Notices::class)->add($scope->id, $item->user_id, 'Change update', "$id-$status", 'changes.index');
            $this->directory->audit($scope->id, $user, 'change.'.$status, compact('id', 'data'));

            return compact('id', 'status');
        });
    }

    private function apply(object $item, string $decision): string
    {
        $source = $item->employee_id ? $this->changes->employee($item->employee_id, true) : $this->trips->get($item->trip_id, true);
        $owner = User::findOrFail($item->user_id);
        $company = $this->directory->memberships($owner)->get($item->company_id);
        if (! $company || ! $this->inScope($company, $item->employee_id, $item->trip_id) || ! $this->policy->allows($company, 'submit') || $source->revision !== $item->revision || ($item->employee_id ? $company->employee_id !== $source->id : $source->user_id !== $owner->id)) {
            return 'needs_revision';
        }
        if ($decision === 'reject') {
            return 'rejected';
        }
        $changes = decrypt($item->proposed);
        if ($item->employee_id) {
            $this->directory->save('employees', $changes + ['revision' => $source->revision + 1], $source->id);

            return 'approved';
        }
        [$trip,$version,$result,$existing] = $this->reprice($source, $company, $changes);
        $fulfillment = false;
        foreach ($result['documents'] as $index => $new) {
            $doc = $existing[$index];
            if (in_array($doc->status, ['issued', 'complete', 'approved'], true)) {
                $this->corrections->request($item, $doc, $new);
                $fulfillment = true;

                continue;
            }
            $this->directory->save('documents', $new + ['revision' => $doc->revision + 1, 'stage' => 0], $doc->id);
            app(NoticeService::class)->document($company->id, $doc->id);
        }
        $this->directory->save('trips', ['revision' => $trip->revision + 1, 'payload' => json_encode($trip->payload), 'destination' => $trip->payload['destination'],
            'departure' => $trip->payload['start'], 'planned' => $result['total'], 'travel_rule_id' => $version->id], $source->id);

        return $fulfillment ? 'fulfillment' : 'approved';
    }
}
