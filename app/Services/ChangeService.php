<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Changes;
use App\Repositories\Directory;
use App\Repositories\Notices;
use App\Repositories\Rules;
use App\Repositories\Trips;
use Illuminate\Validation\ValidationException;

class ChangeService
{
    public function __construct(private Changes $changes, private Directory $directory, private CompanyPolicy $policy, private Trips $trips, private Itinerary $itinerary, private Rules $rules) {}

    public function listing(User $user, bool $review = false, ?int $company = null): array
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

    private function inScope(object $company, ?int $employee, ?int $trip): bool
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

    public function propose(User $user, array $data): array
    {
        return $this->directory->transaction(function () use ($user, $data): array {
            $employee = $data['record_type'] === 'employee';
            $id = (int) $data['record_id'];
            $column = $employee ? 'employee_id' : 'trip_id';
            $source = $employee ? $this->changes->employee($id, true) : $this->trips->get($id, true);
            $scope = $this->policy->require($user, $source->company_id, 'submit');
            abort_unless($employee ? $scope->employee_id === $id : ($source->user_id === $user->id && $source->status === 'submitted'), 403);
            abort_unless($this->inScope($scope, $employee ? $id : null, $employee ? null : $id), 403);
            $current = $employee ? (array) $source : $source->payload;
            $proposed = $data['proposed'];
            if (isset($proposed['people'])) {
                foreach ($proposed['people'] as $index => $person) {
                    abort_unless(is_array($person), 422);
                    $proposed['people'][$index]['legs'] ??= [];
                }
                if ($proposed['people'] == ($current['people'] ?? [])) {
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

            return ['id' => $key, 'status' => 'pending'];
        });
    }

    private function reprice(object $source, object $company, array $changes): array
    {
        $trip = clone $source;
        $trip->payload = array_replace($source->payload, $changes);
        $version = $this->rules->current($company);
        abort_unless($version, 409);
        $result = $this->itinerary->calculate($trip, $company, $version);
        $existing = $this->trips->documents($trip->id);
        if ($existing->count() !== count($result['documents'])) {
            throw ValidationException::withMessages(['people' => 'Keep the existing travelers and legs.']);
        }
        foreach ($result['documents'] as $index => $new) {
            $doc = $existing[$index];
            foreach (['type', 'participant', 'leg'] as $key) {
                abort_unless($new[$key] === $doc->$key, 422);
            }
        }

        return [$trip, $version, $result, $existing];
    }

    public function decide(User $user, int $id, array $data): array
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
                $status = $decision === 'fulfill' ? 'fulfilled' : $this->apply($item, $decision);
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
            if (! array_diff(array_keys($changes), ['purpose']) && $doc->type !== 'STPD') {
                continue;
            }
            if (in_array($doc->status, ['issued', 'complete', 'approved'], true)) {
                $fulfillment = true;

                continue;
            }
            $this->directory->save('documents', $new + ['revision' => $doc->revision + 1, 'stage' => 0], $doc->id);
        }
        $this->directory->save('trips', ['revision' => $trip->revision + 1, 'payload' => json_encode($trip->payload), 'destination' => $trip->payload['destination'],
            'departure' => $trip->payload['start'], 'planned' => $result['total'], 'travel_rule_id' => $version->id], $source->id);

        return $fulfillment ? 'fulfillment' : 'approved';
    }
}
