<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class LegacyRecords
{
    public function __construct(private Directory $directory) {}

    public function company(string $code): object
    {
        return DB::table('companies')->where('code', $code)->firstOrFail();
    }

    public function stage(int $company, string $source, string $table, array $row, ?string $issue): bool
    {
        $key = ['company_id' => $company, 'source' => $source, 'source_table' => $table, 'source_key' => (string) $row['id']];
        $digest = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));
        $existing = DB::table('legacy_records')->where($key)->first();
        if ($existing) {
            if ($existing->digest !== $digest) {
                throw new \DomainException("Conflicting source row $table #".$row['id']);
            }

            return false;
        }
        $this->directory->save('legacy_records', $key + ['digest' => $digest, 'payload' => encrypt($row), 'issue' => $issue]);

        return true;
    }
}
