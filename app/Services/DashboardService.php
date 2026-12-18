<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\LegacyDashboard;
use App\Repositories\Roster;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(private CompanyPolicy $policy, private ReportService $reports, private LegacyDashboard $legacy, private Roster $roster) {}

    public function overview(User $user, Collection $companies, array $filters): array
    {
        $scopes = $companies->filter(fn (object $company): bool => $this->policy->allows($company, 'reports'));
        $scope = isset($filters['company']) ? $scopes->get($filters['company']) : ($scopes->firstWhere('code', 'MLP') ?? $scopes->first());
        if (! $scope) {
            abort_if(isset($filters['company']) || isset($filters['source']), 403);

            return [];
        }
        $period = $filters['period'] ?? now($scope->timezone)->format('Y-m');
        $year = substr($period, 0, 4);
        $legacy = ($filters['source'] ?? 'simobi') === 'legacy';
        $canLegacy = $this->legacy->available($scope);
        $months = [];
        foreach (range(1, 12) as $number) {
            $months[sprintf('%s-%02d', $year, $number)] = array_fill_keys(['flight', 'rail', 'quote', 'actual', 'budget', 'planned', 'hotel', 'hotel_actual', 'missing', 'posted'], 0);
        }
        $categories = [];
        $add = function (string $month, string $category, array $values) use (&$months, &$categories, $period): void {
            if (! isset($months[$month])) {
                return;
            }
            foreach ($values as $key => $value) {
                $months[$month][$key] += $value ?? 0;
            }
            if ($category === '') {
                return;
            }
            $categories[$category] ??= ['flight' => 0, 'month' => 0, 'year' => 0, 'budget' => 0, 'actual' => 0, 'quarters' => []];
            $bucket = &$categories[$category];
            $bucket['flight'] += $values['flight'] ?? 0;
            $bucket['budget'] += $values['budget'] ?? 0;
            $bucket['actual'] += $values['actual'] ?? 0;
            $quarter = 'Q'.ceil(((int) substr($month, 5)) / 3);
            foreach (['budget', 'actual'] as $key) {
                $bucket['quarters'][$quarter][$key] = ($bucket['quarters'][$quarter][$key] ?? 0) + ($values[$key] ?? 0);
            }
            if ($month <= $period) {
                $posted = $values['posted'] ?? $values['actual'] ?? 0;
                $bucket['year'] += $posted;
                if ($month === $period) {
                    $bucket['month'] += $posted;
                }
            }
        };
        $context = compact('scope', 'scopes', 'period', 'year', 'legacy', 'canLegacy');
        if ($legacy) {
            try {
                $data = $this->legacy->load($scope, $period);
            } catch (QueryException) {
                return $context + ['unavailable' => true];
            }
            $staff = $data['staff'];
            $plans = $data['plans'];
            foreach (['flights', 'rail', 'hotels', 'budgets'] as $group) {
                foreach ($data[$group] as $row) {
                    $add($row->period, $row->category ?? '', array_intersect_key((array) $row, $months[$period]));
                }
            }
        } else {
            $summary = $this->reports->summary($user, $scope->id, compact('period'));
            $staff = $summary['staff'];
            $plans = $this->roster->plans($scope, $period)->orderBy('start_date')->get(['name', 'start_date', 'end_date', 'total']);
            foreach ($summary['months'] as $month => $rows) {
                foreach ($rows as $category => $row) {
                    $add($month, $category, [
                        'flight' => $row['flight'], 'rail' => $row['rail'], 'hotel' => $row['hotel'], 'hotel_actual' => $row['hotel_actual'],
                        'budget' => $row['budget'], 'planned' => $row['count'], 'missing' => $row['missing'],
                    ]);
                }
            }
            foreach ($summary['records']->where('type', 'Flight')->whereNotIn('status', ['rejected', 'replaced']) as $row) {
                $scheduled = substr($row->departure, 0, 7);
                $person = json_decode($row->snapshot, true)['person'];
                $category = in_array($person['type'] ?? null, ['Guest', 'Vendor']) ? 'Visitor' : (in_array($row->reason, ['Cuti Roster', 'Onsite']) ? 'Cuti/Onsite' : $row->reason);
                $add($scheduled, '', ['quote' => $row->amount]);
                if ($row->actual_price !== null) {
                    $date = substr(json_decode($row->actual ?? '{}', true)['depart'] ?? $row->departure, 0, 10);
                    $add(substr($date, 0, 7), $category, ['actual' => $row->actual_price, 'posted' => $date <= $summary['today'] ? $row->actual_price : 0]);
                }
            }
        }
        ksort($categories);
        $totals = collect($months);
        $peak = max(1, $totals->max('quote'), $totals->max('actual'), $totals->max('budget'));
        $points = [];
        foreach (['quote', 'actual', 'budget'] as $line) {
            $points[$line] = collect(array_values($months))->map(fn (array $m, int $i): string => ($i * 50).','.round(170 - 160 * $m[$line] / $peak, 2))->implode(' ');
        }

        return $context + compact('staff', 'plans', 'months', 'categories', 'totals', 'points', 'peak');
    }
}
