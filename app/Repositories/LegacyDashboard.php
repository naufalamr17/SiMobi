<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class LegacyDashboard
{
    private const SOURCES = ['MLP' => 'travelmanagementsystem', 'EMAS' => 'tmskes'];

    public function available(object $company): bool
    {
        return app()->environment('local', 'testing') && isset(self::SOURCES[$company->code])
            && in_array('admin', $company->permissions, true) && in_array('*', $company->branches, true);
    }

    public function load(object $company, string $period): array
    {
        abort_unless($this->available($company), 403);
        $db = self::SOURCES[$company->code];
        $year = substr($period, 0, 4);
        $staff = DB::table($db.'.employees')->selectRaw('branch_name as branch,count(*) as total')->groupBy('branch_name')->get();
        $plans = DB::table($db.'.plan_cuti_rosters')->where('period', $period)->orderBy('start_date')->get(['nama_karyawan as name', 'start_date', 'end_date', 'total']);
        $flights = DB::table($db.'.ticket_requests')->whereYear('flight_date', $year)
            ->selectRaw("substr(flight_date,1,7) as period, case when jenis='Perjalanan Dinas' and nik='External' then 'Visitor' when jenis='Perjalanan Dinas' then 'PerDin' when jenis in ('Cuti Roster','Onsite') then 'Cuti/Onsite' else jenis end as category, count(*) as flight, sum(price) as quote, sum(actual_price) as actual, count(*)-count(actual_price) as missing")
            ->groupBy('period', 'category')->get();
        $rail = DB::table($db.'.train_requests')->whereYear('train_date', $year)->selectRaw('substr(train_date,1,7) as period, count(*) as rail')->groupBy('period')->get();
        $hotels = DB::table($db.'.business_trips')->whereYear('start_date', $year)->selectRaw('substr(start_date,1,7) as period,sum(hotel_price) as hotel')->groupBy('period')->get();
        $budgets = DB::table($db.'.rabs')->where('month', 'like', $year.'-%')->selectRaw("month as period, case when type='Perjalanan Dinas' then 'PerDin' else type end as category, sum(planned_amount) as budget,sum(total) as planned")->groupBy('month', 'category')->get();

        return compact('staff', 'plans', 'flights', 'rail', 'hotels', 'budgets');
    }
}
