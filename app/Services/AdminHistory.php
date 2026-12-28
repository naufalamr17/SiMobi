<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\History;
use App\Repositories\Rules;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminHistory
{
    public const REMOVABLE = ['memberships', 'employees', 'trips', 'roster_plans', 'companies'];

    public function __construct(private Directory $directory, private CompanyPolicy $policy, private History $history) {}

    public function administrator(User $actor, string $id, bool $includeDeleted = false): object
    {
        $company = $this->directory->memberships($actor, $includeDeleted)->get($id);
        abort_unless($company && $this->policy->allows($company, 'admin') && in_array('*', $company->branches, true), 403);

        return $company;
    }

    public function activity(User $actor, Request $request): void
    {
        $route = $request->route();
        $name = $route->getName() ?? $route->getActionMethod();
        $id = $route->parameter('company') ?? $request->input('company');
        $parameters = ['document', 'trip', 'change'];
        foreach ($parameters as $parameter) {
            $key = $route->parameter($parameter);
            if ($key) {
                $id = $this->history->context($parameter, $key);
                break;
            }
        }
        if ($route->hasParameter('id')) {
            $parameter = match ($name) {
                'tripStatus' => 'trip', 'ticketDecision' => 'document', 'reviewChange' => 'change', default => null,
            };
            if ($parameter) {
                $id = $this->history->context($parameter, $route->parameter('id'));
            }
        }
        $companies = $this->directory->memberships($actor);
        if ($id && is_scalar($id)) {
            $companies = $companies->only($id);
        }
        foreach ($companies as $company) {
            $this->directory->audit($company->id, $actor, 'activity.'.$name, ['method' => $request->method()]);
        }
    }

    public function listing(User $actor, ?string $id, string $search, bool $deleted): array
    {
        $scopes = $this->policy->scopes($actor, 'admin', $id, true);
        $company = $scopes->get($id);
        $entries = $this->history->entries($company ? [$id] : $scopes->keys()->all(), $search, $deleted);
        foreach ($entries as $entry) {
            $data = decrypt($entry->details);
            $entry->reason = is_string($data['reason'] ?? null) ? $data['reason'] : null;
            $entry->fields = [];
            if ($entry->subject) {
                $before = $data['before'];
                $entry->label = match ($entry->subject) {
                    'companies' => $before->legal_name,
                    'employees', 'roster_plans' => "$before->name · $before->nik",
                    'memberships' => $entry->member_name,
                    'trips' => "$before->reason · $before->destination",
                    default => null,
                };
                foreach ($before as $key => $value) {
                    if ($value !== $data['after']->$key && ! in_array($key, ['updated_at', 'revision'], true)) {
                        $entry->fields[] = $key;
                    }
                }
            }
            unset($entry->details);
        }

        return compact('entries', 'company', 'scopes');
    }

    private function guard(object $scope, User $actor, string $table, object $row, ?object $restore = null): void
    {
        if ($table === 'companies' && ! $restore && app(Rules::class)->openWork($scope->id)) {
            throw ValidationException::withMessages(['record' => 'Resolve open tasks before deleting this company.']);
        }
        if ($table === 'memberships') {
            abort_if($row->user_id === $actor->id, 403);
            $grants = json_decode($row->permissions, true);
            $previous = $restore ? json_decode($restore->permissions, true) : [];
            abort_if(array_diff(array_intersect(['activate', 'override', 'combined', 'admin'], [...$grants, ...$previous]), $scope->permissions), 403);
            if ((! $restore || ! $restore->active || ! in_array('approve', $previous, true) || $row->branches !== $restore->branches) && $this->history->hasWork($scope->id, $row->user_id)) {
                throw ValidationException::withMessages(['record' => 'Reassign pending approvals before changing this membership.']);
            }
        }
        if ($table === 'employees') {
            abort_if($row->id === $scope->employee_id, 403);
            if (! $restore || ! $restore->active) {
                $linked = $this->directory->staff($scope->id)->where('active', true)->firstWhere('employee_id', $row->id);
                if ($linked) {
                    throw ValidationException::withMessages(['record' => 'Disable the linked user first.']);
                }
            }
        }
        abort_if($table === 'trips' && $row->status !== 'draft', 409);
        abort_if($table === 'roster_plans' && $row->document_id !== null, 409);
    }

    public function remove(User $actor, string $id, string $table, string $key, string $reason): void
    {
        abort_unless(in_array($table, self::REMOVABLE, true), 404);
        $this->directory->transaction(function () use ($actor, $id, $table, $key, $reason): void {
            $this->directory->company($id);
            $scope = $this->administrator($actor, $id);
            $before = $this->history->record($id, $table, $key);
            abort_if($before->deleted_at, 409);
            $this->guard($scope, $actor, $table, $before);
            $values = ['deleted_at' => now()];
            if (isset($before->active)) {
                $values['active'] = false;
            }
            if (isset($before->revision)) {
                $values['revision'] = $before->revision + 1;
            }
            $this->directory->save($table, $values, $key);
            $this->history->log($actor, $id, $table, $before, $this->history->record($id, $table, $key), 'deleted', $reason);
        });
    }

    public function undo(User $actor, string $id, string $audit, string $reason): void
    {
        $this->directory->transaction(function () use ($actor, $id, $audit, $reason): void {
            $this->directory->company($id, true);
            $scope = $this->administrator($actor, $id, true);
            $entry = $this->history->entry($id, $audit);
            $table = $entry->subject;
            abort_unless(in_array($table, self::REMOVABLE, true) && ! $entry->reverses, 409);
            abort_if($scope->deleted_at && ($table !== 'companies' || $entry->event !== 'companies.deleted'), 409);
            $data = decrypt($entry->details);
            $current = $this->history->record($id, $table, $entry->record_id);
            $actual = (array) $current;
            $expected = (array) $data['after'];
            if ($table === 'companies') {
                $expected += ['deleted_at' => null, 'role_matrix' => null];
            }
            if ($table === 'memberships') {
                $expected += ['role' => null];
            }
            foreach (['payload', 'branches', 'permissions', 'numbers', 'source'] as $field) {
                if (isset($actual[$field], $expected[$field])) {
                    $actual[$field] = json_decode($actual[$field], true);
                    $expected[$field] = json_decode($expected[$field], true);
                }
            }
            ksort($actual);
            ksort($expected);
            abort_unless($actual === $expected, 409, 'This record changed again. Review the latest version.');
            $restore = $data['before'];
            if ($table === 'memberships') {
                $restore->role ??= CompanyPolicy::role($restore);
                if ($restore->role) {
                    $restore->permissions = json_encode(CompanyPolicy::matrix($scope)[$restore->role]);
                }
            }
            $this->guard($scope, $actor, $table, $current, $restore);
            $values = (array) $restore;
            unset($values['id'],$values['created_at'],$values['updated_at'],$values['company_id'],$values['user_id']);
            if (isset($current->revision)) {
                $values['revision'] = $current->revision + 1;
            }
            $this->directory->save($table, $values, $current->id);
            $this->history->log($actor, $id, $table, $current, $this->history->record($id, $table, $current->id), 'reverted', $reason, $audit);
        });
    }
}
