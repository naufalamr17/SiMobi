<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TABLES = ['companies', 'users', 'employees', 'memberships', 'travel_rules', 'trips', 'documents', 'proofs', 'sequences', 'decisions', 'change_requests', 'roster_plans', 'roster_costs', 'budgets', 'travel_notices', 'document_templates', 'legacy_records', 'audits'];

    private const REFERENCES = [
        'company_id' => 'companies', 'user_id' => 'users', 'employee_id' => 'employees', 'travel_rule_id' => 'travel_rules',
        'trip_id' => 'trips', 'document_id' => 'documents', 'assignee' => 'users', 'reviewer' => 'users', 'previous' => 'change_requests',
        'parent_id' => 'documents', 'ticket_id' => 'documents', 'roster_id' => 'documents', 'reverses' => 'audits',
    ];

    private array $keys = [];

    public function up(): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        if (! $mysql && DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('UUID migration supports MySQL and SQLite.');
        }
        if (Schema::hasColumn('companies', 'legacy_id')) {
            return;
        }
        $indexes = [];
        $tables = [...self::TABLES, 'sessions'];
        foreach ($tables as $table) {
            if (Schema::hasTable('uuid_'.$table) || Schema::hasTable('pre_uuid_'.$table)) {
                throw new RuntimeException("Review previous migration tables before retrying: $table");
            }
        }
        foreach (self::TABLES as $table) {
            foreach (DB::table($table)->orderBy('id')->pluck('id') as $id) {
                $this->keys[$table][$id] = (string) Str::uuid7();
            }
        }
        foreach ($tables as $table) {
            $columns = array_intersect([...array_keys(self::REFERENCES), 'record_id', 'target_id'], Schema::getColumnListing($table));
            if ($table !== 'sessions') {
                $columns[] = 'id';
            }
            if ($mysql) {
                DB::statement("CREATE TABLE uuid_$table LIKE $table");
                $modify = [];
                foreach (Schema::getColumns($table) as $column) {
                    if (in_array($column['name'], $columns, true)) {
                        $modify[] = 'MODIFY `'.$column['name'].'` CHAR(36) '.($column['nullable'] ? 'NULL' : 'NOT NULL');
                    }
                }
                if ($table !== 'sessions') {
                    $modify[] = 'ADD legacy_id BIGINT UNSIGNED NULL UNIQUE';
                }
                DB::statement("ALTER TABLE uuid_$table ".implode(', ', $modify));
            } else {
                $sql = DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
                $sql = str_replace('"'.$table.'"', '"uuid_'.$table.'"', $sql);
                foreach (self::TABLES as $target) {
                    $sql = str_ireplace('references "'.$target.'"', 'references "uuid_'.$target.'"', $sql);
                }
                foreach ($columns as $column) {
                    $sql = preg_replace('/"'.$column.'" integer( primary key autoincrement)?/i', '"'.$column.'" varchar'.($column === 'id' ? ' primary key' : ''), $sql);
                }
                DB::statement($sql);
                if ($table !== 'sessions') {
                    DB::statement("ALTER TABLE uuid_$table ADD COLUMN legacy_id integer");
                    DB::statement('CREATE UNIQUE INDEX uuid_'.$table."_legacy ON uuid_$table(legacy_id)");
                }
                $indexes = array_merge($indexes, DB::table('sqlite_master')->where('type', 'index')->where('tbl_name', $table)->whereNotNull('sql')->pluck('sql')->all());
            }
        }
        Schema::withoutForeignKeyConstraints(function () use ($tables, $mysql, $indexes): void {
            foreach ($tables as $table) {
                DB::table($table)->orderBy('id')->chunkById(100, function ($rows) use ($table): void {
                    foreach ($rows as $row) {
                        DB::table('uuid_'.$table)->insert($this->convert($table, (array) $row));
                    }
                });
                if (DB::table($table)->count() !== DB::table('uuid_'.$table)->count()) {
                    throw new RuntimeException("Changed row count for $table");
                }
            }
            if (! $mysql) {
                foreach (array_reverse($tables) as $table) {
                    Schema::drop($table);
                }
                foreach ($tables as $table) {
                    Schema::rename('uuid_'.$table, $table);
                }
                foreach ($indexes as $sql) {
                    DB::statement($sql);
                }
                if (DB::select('PRAGMA foreign_key_check')) {
                    throw new RuntimeException('Orphaned UUID references');
                }
            }
        });
        if ($mysql) {
            $renames = [];
            foreach ($tables as $table) {
                foreach (Schema::getForeignKeys($table) as $index => $fk) {
                    $columns = implode('`,`', $fk['columns']);
                    $references = implode('`,`', $fk['foreign_columns']);
                    DB::statement("ALTER TABLE uuid_$table ADD CONSTRAINT uuid_{$table}_$index FOREIGN KEY (`$columns`) REFERENCES uuid_{$fk['foreign_table']} (`$references`) ON DELETE {$fk['on_delete']} ON UPDATE {$fk['on_update']}");
                }
                $renames[] = "$table TO pre_uuid_$table, uuid_$table TO $table";
            }
            DB::statement('RENAME TABLE '.implode(', ', $renames));
        }
    }

    private function key(string $table, mixed $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $this->keys[$table][$id] ?? throw new RuntimeException("Missing $table mapping for $id");
    }

    private function convert(string $table, array $row): array
    {
        if ($table === 'sessions') {
            $row['user_id'] = $this->keys['users'][$row['user_id']] ?? null;

            return $row;
        }
        $row['legacy_id'] = $row['id'];
        $row['id'] = $this->key($table, $row['id']);
        foreach (self::REFERENCES as $column => $parent) {
            if (isset($row[$column])) {
                $row[$column] = $this->key($parent, $row[$column]);
            }
        }
        if (isset($row['target_id'])) {
            $row['target_id'] = $this->key($row['target_table'], $row['target_id']);
        }
        if ($table === 'documents' && preg_match('/^correction-(\d+)$/', $row['link_type'] ?? '', $match)) {
            $row['link_type'] = 'correction-'.$this->key('change_requests', $match[1]);
        }
        foreach (match ($table) {
            'documents' => ['route', 'snapshot'],'trips' => ['payload'],'travel_rules' => ['settings'],default => [],
        } as $field) {
            $value = json_decode($row[$field], true, 512, JSON_THROW_ON_ERROR);
            $row[$field] = json_encode($this->references($value, $field), JSON_THROW_ON_ERROR);
        }
        if ($table === 'change_requests') {
            foreach (['original', 'proposed'] as $field) {
                $row[$field] = encrypt($this->references(decrypt($row[$field]), $field));
            }
        }
        if ($table === 'travel_notices') {
            $payload = decrypt($row['payload']);
            if (isset($payload['parameters'][0])) {
                $target = match ($payload['route']) {
                    'tasks.show' => 'documents','trips.show' => 'trips',default => null,
                };
                if ($target) {
                    $payload['parameters'][0] = $this->key($target, $payload['parameters'][0]);
                }
            }
            if (isset($payload['parameters']['company'])) {
                $payload['parameters']['company'] = $row['company_id'];
            }
            $row['payload'] = encrypt($payload);
        }
        if ($table === 'audits' && $row['subject']) {
            $row['record_id'] = $this->key($row['subject'], $row['record_id']);
            $details = decrypt($row['details']);
            foreach (['before', 'after'] as $field) {
                $details[$field] = (object) $this->convert($row['subject'], (array) $details[$field]);
            }
            $row['details'] = encrypt($details);
        }

        return $row;
    }

    private function references(mixed $value, string $field): mixed
    {
        if (is_array($value)) {
            foreach ($value as $name => $item) {
                $value[$name] = $this->references($item, in_array($field, ['routes', 'route', 'substitutes'], true) ? 'route' : (string) $name);
            }

            return $value;
        }
        $target = match ($field) {
            'route','reviewer','substitute','assignee' => 'users','proof' => 'proofs','rule' => 'travel_rules',
            'employee_id' => 'employees','company_id' => 'companies',default => null,
        };

        return $target && is_numeric($value) ? $this->key($target,$value) : $value;
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the verified pre-migration backup. New UUID records have no integer equivalent.');
    }
};
