<?php

namespace App\Console\Commands;

use App\Services\LegacyReconciliation;
use Illuminate\Console\Command;
use Throwable;

class ReconcileLegacy extends Command
{
    protected $signature = 'simobi:reconcile {source : TravelManagementSystem or TravelMngSys} {manifest : Reviewed JSON with company, reviewer, reason, records keyed by table:id and optional totals} {--apply : Commit only a fully reviewed and reconciled batch}';

    protected $description = 'Rehearse reviewed legacy mappings with rollback, source totals, file verification and replay checks';

    public function handle(LegacyReconciliation $service): int
    {
        try {
            $path = $this->argument('manifest');
            if (! is_file($path) || ! is_readable($path)) {
                $this->error('Provide a readable reviewed mapping file.');

                return self::FAILURE;
            }
            $manifest = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            $result = $service->run($this->argument('source'), $manifest, (bool) $this->option('apply'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            $this->info($this->option('apply') ? 'Reconciled.' : 'Rehearsal rolled back.');

            return self::SUCCESS;
        } catch (\DomainException|\JsonException $error) {
            $this->error($error->getMessage());
        } catch (Throwable $error) {
            $this->error('Import stopped. Check the reviewed mappings, constraints and private storage.');
        }

        return self::FAILURE;
    }
}
