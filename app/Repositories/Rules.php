<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Rules
{
    public function versions(int $company): Collection
    {
        return DB::table('travel_rules')->where('company_id', $company)->orderByDesc('effective')->orderByDesc('id')->get()->each(function (object $version): void {
            $version->settings = json_decode($version->settings, true);
        });
    }

    public function openWork(int $company): bool
    {
        return DB::table('change_requests')->where('company_id', $company)->whereIn('status', ['pending', 'fulfillment'])->exists()
            || DB::table('documents')->join('trips', 'trips.id', '=', 'documents.trip_id')->where('trips.company_id', $company)
                ->whereIn('documents.status', ['pending', 'awaiting_ticket', 'issued'])->exists();
    }

    public function current(object $company): ?object
    {
        $today = now($company->timezone)->toDateString();

        return $this->versions($company->id)->first(fn (object $version) => $version->published && $version->effective <= $today);
    }

    public function team(int $company, string $ability, ?string $branch = null): Collection
    {
        return DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('employees as e', 'e.id', '=', 'm.employee_id')
            ->where('m.company_id', $company)->where('m.active', 1)->where('u.active', 1)->where('e.active', 1)
            ->whereJsonContains('m.permissions', $ability)->where(function ($query) use ($branch): void {
                if ($branch) {
                    $query->whereJsonContains('m.branches', '*')->orWhereJsonContains('m.branches', $branch);
                }
            })->orderBy('u.name')->pluck('u.name', 'u.id');
    }
}
