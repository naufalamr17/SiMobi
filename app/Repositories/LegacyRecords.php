<?php

namespace App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class LegacyRecords
{
    public function __construct(private Directory $directory) {}

    public function company(string $code): object
    {
        return DB::table('companies')->whereNull('deleted_at')->where('code', $code)->firstOrFail();
    }

    public function run(bool $apply, callable $import): array
    {
        DB::beginTransaction();
        try {
            $result = $import();
            if ($apply) {
                DB::commit();
            } else {
                DB::rollBack();
            }

            return $result;
        } catch (Throwable $error) {
            DB::rollBack();
            throw $error;
        }
    }

    public function staged(string $company, string $source): Collection
    {
        return DB::table('legacy_records')->where('company_id', $company)->where('source', $source)->orderBy('id')->lockForUpdate()->get()
            ->keyBy(fn (object $entry): string => $entry->source_table.':'.$entry->source_key);
    }

    public function target(string $table, string $id): ?object
    {
        return DB::table($table)->where('id', $id)->first();
    }

    public function stage(string $company, string $source, string $table, array $row, ?string $issue): bool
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
