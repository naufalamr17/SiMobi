<?php

namespace App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Roster
{
    public function plans(object $company, string $period): Builder
    {
        return DB::table('roster_plans')->where('company_id', $company->id)->where('period', $period)
            ->when(! in_array('*', $company->branches, true), fn ($q) => $q->whereIn('branch', $company->branches));
    }

    public function actuals(object $company, string $period): Builder
    {
        return DB::table('documents as d')->join('trips as t', 't.id', '=', 'd.trip_id')->where('t.company_id', $company->id)
            ->where('d.type', 'Roster')->where('d.departure', 'like', $period.'-%')
            ->when(! in_array('*', $company->branches, true), fn ($q) => $q->whereIn('d.branch', $company->branches))
            ->select('d.id', 'd.nik', 'd.traveler', 'd.departure', 'd.amount', 't.submitted_at', 't.payload', 'd.participant', 'd.trip_id');
    }

    public function tickets(object $company): Builder
    {
        return DB::table('documents as d')->join('trips as t', 't.id', '=', 'd.trip_id')->where('t.company_id', $company->id)
            ->whereIn('d.type', ['Flight', 'Rail'])->whereNotIn('d.status', ['rejected', 'replaced'])
            ->when(! in_array('*', $company->branches, true), fn ($q) => $q->whereIn('d.branch', $company->branches));
    }
}
