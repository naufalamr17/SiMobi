<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Changes
{
    public function employee(int $id, bool $lock = false): object
    {
        return DB::table('employees')->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function pending(string $column, int $id): ?object
    {
        return DB::table('change_requests')->where($column, $id)->whereIn('status', ['pending', 'fulfillment'])->first();
    }

    public function find(int $id, bool $lock = false): object
    {
        return DB::table('change_requests')->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    public function list(Collection $companies, ?User $owner): Collection
    {
        return DB::table('change_requests as c')->join('users as u', 'u.id', '=', 'c.user_id')->whereIn('c.company_id', $companies->keys())
            ->when($owner, fn ($q) => $q->where('c.user_id', $owner->id), fn ($q) => $q->whereIn('c.status', ['pending', 'fulfillment']))
            ->select('c.*', 'u.name')->latest('c.id')->get();
    }

    public function reviewers(int $company, int $owner, ?int $employee): Collection
    {
        return DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.company_id', $company)
            ->where('u.active', 1)->where('m.active', 1)->whereJsonContains('m.permissions', 'admin')->where('m.user_id', '<>', $owner)
            ->when($employee, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('employee_id')->orWhere('employee_id','<>',$employee)))->pluck('user_id');
    }
}
