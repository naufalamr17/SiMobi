<?php

namespace App\Repositories;

use App\Models\User;
use App\Policies\CompanyPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WorkQueue
{
    public function __construct(private CompanyPolicy $policy) {}

    public function awaitingCorrection(object $document): bool
    {
        return DB::table('change_requests')->where('trip_id', $document->trip_id)->where('status', 'fulfillment')
            ->get(['id'])->contains(fn (object $item): bool => $document->link_type === "correction-$item->id" || $this->linked($document->id, "correction-$item->id"));
    }

    public function linked(string $id, string $kind): bool
    {
        return DB::table('documents')->where('parent_id', $id)->where('link_type', $kind)->exists();
    }

    public function visible(User $user, Collection $companies, bool $tasks = true): Builder
    {
        return DB::table('documents as d')->join('trips as t', 'd.trip_id', '=', 't.id')
            ->join('users as creator', 'creator.id', '=', 't.user_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'd.assignee')
            ->select('d.*', 'creator.name as creator_name', 'reviewer.name as reviewer_name', 't.company_id', 't.user_id', DB::raw('COALESCE(d.ticket_reason,t.reason) as reason'), 't.numbers', 't.destination', 't.payload', 't.travel_rule_id')
            ->where(function (Builder $scope) use ($companies, $tasks, $user): void {
                $scope->whereRaw('1=0');
                foreach ($companies as $company) {
                    if (! $company->linked) {
                        continue;
                    }
                    $scope->orWhere(function (Builder $branch) use ($company, $user, $tasks): void {
                        $branch->where('t.company_id', $company->id);
                        if (! in_array('*', $company->branches, true)) {
                            $branch->whereIn('d.branch', $company->branches);
                        }
                        $branch->where(function (Builder $eligible) use ($user, $company, $tasks): void {
                            $eligible->whereRaw('1=0');
                            if (! $tasks && $this->policy->allows($company, 'submit')) {
                                $eligible->orWhere('t.user_id', $user->id);
                            }
                            if (! $tasks && $this->policy->allows($company, 'issue')) {
                                $eligible->orWhere(fn (Builder $tickets) => $tickets->where('d.type', 'Flight')->whereIn('d.status', ['issued', 'complete', 'replaced']));
                            }
                            if (! $tasks && $this->policy->allows($company, 'reports')) {
                                $eligible->orWhereRaw('1=1');
                            }
                            if (! $tasks && $this->policy->canFinalize($company)) {
                                $eligible->orWhere(fn (Builder $query) => $query->where('d.status', 'pending')->where('t.user_id', '<>', $user->id));
                            }
                            if ($this->policy->allows($company, 'approve')) {
                                $eligible->orWhere(fn (Builder $query) => $query->where('d.status', 'pending')->where('d.assignee', $user->id)->where('t.user_id', '<>', $user->id));
                            }
                            if ($this->policy->allows($company, 'actual')) {
                                $eligible->orWhere(fn (Builder $forms) => $forms->where('d.type', 'FPD')->whereIn('d.status', $tasks ? ['approved'] : ['approved', 'complete']));
                            }
                            foreach (['issue' => 'awaiting_ticket', 'actual' => 'issued'] as $grant => $status) {
                                if ($this->policy->allows($company, $grant)) {
                                    $eligible->orWhere('d.status', $status);
                                }
                            }
                        });
                    });
                }
            });
    }

    public function filtered(Builder $query, array $filters): Builder
    {
        foreach (['company' => 't.company_id', 'status' => 'd.status', 'type' => 'd.type', 'stage' => 'd.stage'] as $name => $field) {
            if (isset($filters[$name])) {
                if ($filters[$name] === 'Hotel') {
                    $query->where('d.type', 'FPD')->where('d.snapshot->person->lodging', 'Hotel');
                } else {
                    $query->where($field, $name === 'stage' ? $filters[$name] - 1 : $filters[$name]);
                }
            }
        }
        if (isset($filters['q'])) {
            $query->whereAny(['d.traveler', 'd.nik', 't.numbers', 't.destination'], 'like', '%'.$filters['q'].'%');
        }
        foreach (['from' => '>=', 'to' => '<='] as $name => $operator) {
            if (isset($filters[$name])) {
                $query->where('d.departure', $operator, $filters[$name]);
            }
        }

        return $query->orderBy('d.departure')->orderBy('d.id');
    }

    public function reviewers(string $company, array $ids): Collection
    {
        return DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('employees as e', 'e.id', '=', 'm.employee_id')->where('m.company_id', $company)
            ->whereIn('m.user_id', $ids)->get(['m.user_id', 'u.name', 'e.position'])->keyBy('user_id');
    }

    public function history(string $id): Collection
    {
        return DB::table('decisions')->join('users', 'users.id', '=', 'decisions.user_id')->where('document_id', $id)
            ->select('decisions.*', DB::raw('COALESCE(decisions.actor_name, users.name) as name'))->orderBy('decisions.id')->get();
    }

    public function lock(string $id): object
    {
        return DB::table('documents')->where('id', $id)->lockForUpdate()->firstOrFail();
    }
}
