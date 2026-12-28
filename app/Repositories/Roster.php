<?php

namespace App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Roster
{
    public function plans(object $company, string $period, bool $withDeleted = false): Builder
    {
        return DB::table('roster_plans')->when(! $withDeleted, fn ($query) => $query->whereNull('deleted_at'))->where('company_id', $company->id)->where('period', $period)
            ->when(! in_array('*', $company->branches, true), fn ($q) => $q->whereIn('branch', $company->branches));
    }

    private function documents(object $company): Builder
    {
        return DB::table('documents as d')->join('trips as t', 't.id', '=', 'd.trip_id')->where('t.company_id', $company->id)
            ->whereNotIn('d.status', ['rejected', 'replaced'])
            ->where(function (Builder $visible): void {
                $visible->whereNull('d.link_type')->orWhere('d.link_type', 'not like', 'correction-%')
                    ->orWhereExists(fn (Builder $parent) => $parent->from('documents as original')->whereColumn('original.id', 'd.parent_id')->where('original.status', 'replaced'));
            })
            ->when(! in_array('*', $company->branches, true), fn ($q) => $q->whereIn('d.branch', $company->branches));
    }

    public function actuals(object $company, string $period): Builder
    {
        return $this->documents($company)->where('d.type', 'Roster')->where('d.departure', 'like', $period.'-%')
            ->select('d.id', 'd.nik', 'd.traveler', 'd.departure', 'd.amount', 't.submitted_at', 'd.participant', 'd.trip_id', 'd.branch');
    }

    public function tickets(object $company): Builder
    {
        return $this->documents($company)->whereIn('d.type', ['Flight', 'Rail'])
            ->select('d.id', 'd.nik', 'd.trip_id', 'd.participant', 'd.type', 'd.departure', 'd.actual_price', 'd.is_return', 't.reason', 'd.ticket_reason', 'd.branch');
    }

    public function costs(array $ids): Builder
    {
        return DB::table('roster_costs')->whereIn('roster_id', $ids);
    }

    public function transfer(object $original, string $replacement): void
    {
        if ($original->type === 'Roster') {
            DB::table('roster_plans')->where('document_id', $original->id)->update(['document_id' => $replacement]);
            DB::table('roster_costs')->where('roster_id', $original->id)->update(['roster_id' => $replacement]);
        } elseif ($original->leg) {
            DB::table('roster_costs')->where('ticket_id', $original->id)->update(['ticket_id' => $replacement]);
        }
    }

    public function availableOnsite(object $company): Builder
    {
        return $this->tickets($company)->where('t.reason', 'Onsite')
            ->whereNotExists(fn (Builder $used) => $used->from('roster_costs')->whereColumn('ticket_id', 'd.id'));
    }
}
