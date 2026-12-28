<?php

namespace App\Repositories;

use App\Policies\CompanyPolicy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Rules
{
    public function templates(string $company): Collection
    {
        return DB::table('document_templates as d')->join('travel_rules as r', 'd.travel_rule_id', '=', 'r.id')->where('r.company_id', $company)->get(['d.*', 'r.legacy_id as old_version'])->keyBy('travel_rule_id');
    }

    public function versions(string $company): Collection
    {
        return DB::table('travel_rules')->where('company_id', $company)->orderByDesc('effective')->orderByDesc('id')->get()->each(function (object $version): void {
            $version->settings = json_decode($version->settings, true);
        });
    }

    public function openWork(string $company): bool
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

    public function pending(object $company): Collection
    {
        return DB::table('documents as d')->join('trips as t', 'd.trip_id', '=', 't.id')->where('t.company_id', $company->id)->where('d.status', 'pending')
            ->when(! in_array('*', $company->branches, true), fn ($query) => $query->whereIn('d.branch', $company->branches))
            ->whereNotNull('d.snapshot->approval->substitutes')->get(['d.id', 'd.stage', 'd.type', 'd.traveler', 'd.departure', 'd.snapshot', 'd.assignee', 'd.revision', 'd.branch', 't.user_id']);
    }

    public function team(string $company, string $ability, ?string $branch = null): Collection
    {
        return $this->teamQuery($company, $ability, $branch)->pluck('u.name', 'u.id');
    }

    public function administrators(string $company, string $branch): Collection
    {
        return $this->teamQuery($company, 'admin', $branch)
            ->get(['m.user_id', 'm.role', 'm.permissions'])
            ->filter(fn (object $member) => CompanyPolicy::role($member) === 'Administrator')
            ->pluck('user_id');
    }

    private function teamQuery(string $company, string $ability, ?string $branch): Builder
    {
        return DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')->join('employees as e', 'e.id', '=', 'm.employee_id')
            ->where('m.company_id', $company)->where('m.active', 1)->where('u.active', 1)->where('e.active', 1)
            ->whereNull('m.deleted_at')->whereNull('e.deleted_at')
            ->whereJsonContains('m.permissions', $ability)->where(function ($query) use ($branch): void {
                if ($branch) {
                    $query->whereJsonContains('m.branches', '*')->orWhereJsonContains('m.branches', $branch);
                }
            })->orderBy('u.name');
    }
}
