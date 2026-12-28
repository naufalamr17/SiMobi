<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Changes
{
    public function employee(string $id, bool $lock = false): object
    {
        return DB::table('employees')->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function pending(string $column, string $id): ?object
    {
        return DB::table('change_requests')->where($column, $id)->whereIn('status', ['pending', 'fulfillment'])->first();
    }

    public function find(string $id, bool $lock = false): object
    {
        return DB::table('change_requests')->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function list(Collection $companies, ?User $owner): Collection
    {
        return DB::table('change_requests as c')->join('users as u', 'u.id', '=', 'c.user_id')->whereIn('c.company_id', $companies->keys())
            ->when($owner, fn ($q) => $q->where('c.user_id', $owner->id), fn ($q) => $q->whereIn('c.status', ['pending', 'fulfillment']))
            ->select('c.*', 'u.name')->latest('c.id')->get();
    }

    public function corrections(object $item): Collection
    {
        return DB::table('documents')->where('trip_id', $item->trip_id)->where('link_type', "correction-$item->id")
            ->orderBy('id')->get(['id', 'type', 'traveler', 'departure', 'parent_id', 'status']);
    }

    public function branches(?string $employee, ?string $trip): array
    {
        if ($employee) {
            return [$this->employee($employee)->branch];
        }

        return DB::table('documents')->where('trip_id', $trip)->distinct()->pluck('branch')->all();
    }

    public function reviewers(string $company, string $owner, ?string $employee, ?string $trip): Collection
    {
        $branches = $this->branches($employee, $trip);

        return DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.company_id', $company)
            ->where(function ($scope) use ($branches): void {
                $scope->whereJsonContains('m.branches', '*');
                if ($branches) {
                    $scope->orWhere(function ($assigned) use ($branches): void {
                        foreach ($branches as $branch) {
                            $assigned->whereJsonContains('m.branches', $branch);
                        }
                    });
                }
            })->where('u.active', 1)->where('m.active', 1)->whereJsonContains('m.permissions', 'admin')->where('m.user_id', '<>', $owner)
            ->when($employee, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('employee_id')->orWhere('employee_id', '<>', $employee)))->pluck('user_id');
    }
}
