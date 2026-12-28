<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Notices
{
    public function add(string $company, ?string $user, string $event, string $reference, string $route, array $parameters = [], ?string $backup = null): void
    {
        $key = hash('sha256', json_encode([$company, $user, $event, $reference, $backup]));
        DB::table('travel_notices')->insertOrIgnore(['id' => (string) Str::uuid7(),
            'company_id' => $company, 'user_id' => $user, 'event' => $event, 'fingerprint' => $key,
            'payload' => encrypt(compact('route', 'parameters', 'backup')), 'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function inbox(User $user): Builder
    {
        return DB::table('travel_notices as n')
            ->join('companies as c', 'c.id', '=', 'n.company_id')
            ->join('memberships as m', fn ($join) => $join->on('m.company_id', '=', 'n.company_id')->on('m.user_id', '=', 'n.user_id'))
            ->where('n.user_id', $user->id)->where('m.active', true)
            ->whereNull('c.deleted_at')->whereNull('m.deleted_at')->where('n.state', '!=', 'skipped')
            ->select('n.*', 'c.code');
    }

    public function companies(): Collection
    {
        return DB::table('companies')->whereNull('deleted_at')->where('status', 'active')->get();
    }

    public function flights(object $company): Collection
    {
        $date = now($company->timezone)->startOfDay();

        return DB::table('documents as d')->join('trips as t', 't.id', '=', 'd.trip_id')
            ->where('t.company_id', $company->id)->where('d.type', 'Flight')->whereIn('d.status', ['pending', 'awaiting_ticket'])
            ->whereBetween('d.departure', [$date->toDateString(), $date->addDays(7)->toDateString()])->get(['d.id', 'd.branch', 'd.assignee', 'd.status']);
    }

    public function pending(): Collection
    {
        return DB::table('travel_notices as n')->join('companies as c', 'c.id', '=', 'n.company_id')
            ->whereNull('c.deleted_at')
            ->whereNull('n.closed_at')->where('n.available_at', '<=', now())->orderBy('n.id')->limit(100)->get(['n.*', 'c.code']);
    }

    public function finish(object $notice, string $state): void
    {
        DB::table('travel_notices')->where('id', $notice->id)->update([
            'state' => $state, 'attempts' => $notice->attempts + 1, 'updated_at' => now(),
            'closed_at' => $state === 'retry' ? null : now(), 'available_at' => now()->addMinutes(min(60, 2 ** min($notice->attempts, 6))),
        ]);
    }
}
