<?php

namespace App\Repositories;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Trips
{
    public function __construct(private Directory $directory) {}

    public function mine(User $user, Collection $companies): LengthAwarePaginator
    {
        return DB::table('trips')->whereNull('deleted_at')->where('user_id', $user->id)->where(function ($visible) use ($companies): void {
            $visible->whereRaw('1=0');
            foreach ($companies as $company) {
                $visible->orWhere(function ($scope) use ($company): void {
                    $scope->where('company_id', $company->id);
                    if (! in_array('*', $company->branches, true)) {
                        $scope->whereNotExists(fn ($query) => $query->from('documents')->whereColumn('trip_id', 'trips.id')->whereNotIn('branch', $company->branches));
                    }
                });
            }
        })->latest('id')->paginate(15);
    }

    public function get(string $id, bool $lock = false): object
    {
        $trip = DB::table('trips')->whereNull('deleted_at')->where('id', $id)->when($lock, fn ($query) => $query->lockForUpdate())->firstOrFail();
        $trip->payload = json_decode($trip->payload, true);
        $trip->numbers = json_decode($trip->numbers ?? '{}', true);

        return $trip;
    }

    public function isDeletedDraft(User $user, string $id): bool
    {
        return DB::table('trips')->where('id', $id)->where('user_id', $user->id)
            ->where('status', 'draft')->whereNotNull('deleted_at')->exists();
    }

    public function documents(string $trip, bool $lock = false): Collection
    {
        return DB::table('documents')->where('trip_id', $trip)->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
    }

    public function proof(string $trip, string $leg, string $id): object
    {
        return DB::table('proofs')->where('trip_id', $trip)->where('leg', $leg)->where('id', $id)->firstOrFail();
    }

    public function number(object $company, array $settings, string $type): string
    {
        $date = now($company->timezone);
        $key = ['company_id' => $company->id, 'region' => $settings['region'], 'type' => $type, 'year' => $date->year];
        $row = DB::table('sequences')->where($key)->lockForUpdate()->first();
        $next = max($settings['sequence'], ($row?->last ?? 0) + 1);
        $this->directory->save('sequences', $key + ['last' => $next], $row?->id);
        $month = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][$date->month - 1];

        return sprintf('%03d/%s.%s-%s/%s/%d', $next, $settings['prefix'], $type, $settings['region'], $month, $date->year);
    }
}
