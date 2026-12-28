<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class History
{
    public function entries(array $companies, string $search, bool $deleted): LengthAwarePaginator
    {
        return DB::table('audits as a')->join('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('audits as undo', 'undo.reverses', '=', 'a.id')
            ->whereIn('a.company_id', $companies)
            ->when($search !== '', fn ($q) => $q->whereAny(['u.name', 'a.event'], 'like', "%$search%"))
            ->when($deleted, fn ($q) => $q->where('a.event', 'like', '%.deleted')->whereNull('undo.id'))
            ->leftJoin('memberships as m', fn ($join) => $join->on('m.id', '=', 'a.record_id')->on('m.company_id', '=', 'a.company_id')->where('a.subject', 'memberships'))
            ->leftJoin('users as member', 'member.id', '=', 'm.user_id')
            ->select('a.*', 'u.name', 'undo.id as undone', 'member.name as member_name')
            ->latest('a.id')->paginate(20)->withQueryString();
    }

    public function entry(string $company, string $id): object
    {
        $entry = DB::table('audits')->where('company_id', $company)->whereNotNull('subject')->where('id', $id)->lockForUpdate()->firstOrFail();
        abort_if(DB::table('audits')->where('reverses', $id)->exists(), 409);

        return $entry;
    }

    public function record(string $company, string $table, string $id): object
    {
        return DB::table($table)->where($table === 'companies' ? 'id' : 'company_id', $company)->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    public function hasWork(string $company, string $user): bool
    {
        return DB::table('documents as d')->join('trips as t', 'd.trip_id', '=', 't.id')->where('t.company_id', $company)
            ->where('d.status', 'pending')->where('d.assignee', $user)->exists();
    }

    public function log(User $actor, string $company, string $table, object $before, object $after, string $action, string $reason, ?string $reverse = null): void
    {
        DB::table('audits')->insert(['id' => (string) Str::uuid7(),
            'company_id' => $company, 'user_id' => $actor->id, 'event' => "$table.$action",
            'subject' => $table, 'record_id' => $before->id, 'reverses' => $reverse,
            'details' => encrypt(compact('before', 'after', 'reason')), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function context(string $parameter, string $id): ?string
    {
        return match ($parameter) {
            'document' => DB::table('documents as d')->join('trips as t', 't.id', '=', 'd.trip_id')->where('d.id', $id)->value('t.company_id'),
            'change' => DB::table('change_requests')->where('id', $id)->value('company_id'),
            'trip' => DB::table('trips')->where('id', $id)->value('company_id'),
            default => null,
        };
    }
}
