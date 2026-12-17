<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Reports
{
    public function rows(object $company, int $year): Collection
    {
        return DB::table('documents as d')->join('trips as t', 'd.trip_id', '=', 't.id')
            ->where('t.company_id', $company->id)->whereYear('d.departure', $year)
            ->when(! in_array('*', $company->branches, true), fn ($q) => $q->whereIn('d.branch', $company->branches))
            ->where(function ($billable): void {
                $billable->whereNull('d.link_type')->orWhere('d.link_type', 'not like', 'correction-%')
                    ->orWhereExists(fn ($parent) => $parent->from('documents as original')->whereColumn('original.id', 'd.parent_id')->where('original.status', 'replaced'));
            })
            ->whereIn('d.type', ['Flight', 'Rail', 'FPD', 'Roster'])
            ->select('d.*', DB::raw('COALESCE(d.ticket_reason,t.reason) as reason'))->orderBy('d.departure')->get();
    }

    public function budgets(int $company, int $year): Collection
    {
        return DB::table('budgets')->where('company_id', $company)->where('period', 'like', $year.'-%')->latest('id')->get();
    }
}
