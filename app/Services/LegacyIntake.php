<?php

namespace App\Services;

use App\Repositories\Directory;
use App\Repositories\LegacyRecords;
use DomainException;

class LegacyIntake
{
    private const SOURCES = ['TravelManagementSystem' => 'MLP', 'TravelMngSys' => 'EMAS'];

    private const TABLES = ['employees', 'users', 'surat_tugas', 'business_trips', 'ticket_requests', 'train_requests', 'externals', 'onboarding_user', 'allowences', 'cuti_rosters', 'plan_cuti_rosters', 'rabs', 'flights'];

    public function __construct(private Directory $directory, private LegacyRecords $records) {}

    public function stage(string $source, string $path): array
    {
        if (! isset(self::SOURCES[$source]) || ! is_file($path) || ! is_readable($path)) {
            throw new DomainException('Choose a recognized source and readable masked JSONL extract.');
        }
        $company = $this->records->company(self::SOURCES[$source]);

        return $this->directory->transaction(function () use ($company, $source, $path): array {
            $this->directory->company($company->id);
            $counts = [];
            foreach (new \SplFileObject($path) as $offset => $line) {
                if (! trim($line)) {
                    continue;
                }
                $entry = json_decode($line, true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
                $table = $entry['table'] ?? null;
                $row = $entry['row'] ?? null;
                if (! in_array($table, self::TABLES, true) || ! is_array($row) || ! isset($row['id']) || ! is_scalar($row['id']) || ! ctype_digit((string) $row['id'])) {
                    throw new DomainException('Invalid table or source key at line '.($offset + 1));
                }
                foreach ($row as $key => $value) {
                    if (preg_match('/password|token|secret|session|credential|api_key/i', $key) || (! is_scalar($value) && $value !== null)) {
                        throw new DomainException('Exclude credentials and nested values at line '.($offset + 1));
                    }
                }
                $issue = match (true) {
                    in_array($table, ['users', 'employees'], true) => 'HR identity review',
                    ! empty($row['attachment']) && empty($row['file_hash']) => 'Operations file verification',
                    ! empty($row['status']) && empty($row['verified_stage']) => 'Operations stage review',
                    default => null,
                };
                $counts[$table] ??= ['added' => 0, 'replayed' => 0, 'review' => 0];
                $added = $this->records->stage($company->id, $source, $table, $row, $issue);
                $counts[$table][$added ? 'added' : 'replayed']++;
                if ($issue) {
                    $counts[$table]['review']++;
                }
            }

            return $counts;
        });
    }
}
