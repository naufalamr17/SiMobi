<?php

namespace App\Console\Commands;

use App\Services\LegacyIntake;
use Illuminate\Console\Command;

class ImportLegacy extends Command
{
    protected $signature = 'simobi:stage {source : TravelManagementSystem or TravelMngSys} {path : Masked JSONL with table and row objects, including row.id}';

    protected $description = 'Stage source records for reconciliation without granting access or dispatching legacy notifications';

    public function handle(LegacyIntake $service): int
    {
        try {
            $counts = $service->stage($this->argument('source'), $this->argument('path'));
        } catch (\DomainException|\JsonException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        foreach ($counts as $table => $stats) {
            $this->line("$table · {$stats['added']} added · {$stats['replayed']} replayed · {$stats['review']} require review");
        }

        return self::SUCCESS;
    }
}
