<?php

namespace App\Services;

use App\Repositories\Rules;
use Illuminate\Validation\ValidationException;

class ApprovalMatrix
{
    private const FILTERS = ['process', 'reason', 'traveler', 'branch', 'position', 'sponsor', 'grade', 'hotel'];

    public function __construct(private Rules $rules) {}

    public function validate(int $company, array $paths): void
    {
        $previous = [];
        foreach ($paths as $index => $path) {
            $members = [];
            foreach ($path['stages'] as $stage) {
                $members[] = (int) $stage['reviewer'];
                if (! empty($stage['substitute'])) {
                    $members[] = (int) $stage['substitute'];
                }
            }
            $team = $this->rules->team($company, 'approve', $path['branch'] ?? null);
            if (count($members) !== count(array_unique($members)) || array_diff($members, $team->keys()->all())) {
                throw ValidationException::withMessages(["matrix.$index.stages" => 'Select distinct active reviewers and substitutes with branch access.']);
            }
            $min = $path['min'] ?? 0;
            $max = $path['max'] ?? PHP_INT_MAX;
            if ($min > $max || (isset($path['hotel']) && $path['process'] !== 'FPD')) {
                throw ValidationException::withMessages(["matrix.$index" => 'Check the amount range. Hotel conditions apply to FPD only.']);
            }
            foreach ($previous as $other) {
                if ($min > ($other['max'] ?? PHP_INT_MAX) || $max < ($other['min'] ?? 0)) {
                    continue;
                }
                foreach (self::FILTERS as $filter) {
                    if (isset($path[$filter],$other[$filter]) && $path[$filter] !== $other[$filter]) {
                        continue 2;
                    }
                }
                throw ValidationException::withMessages(["matrix.$index" => 'Two approval paths overlap. Specify distinct conditions or amount ranges.']);
            }
            $previous[] = $path;
        }
    }

    public function select(array $settings, string $process, int $amount, array $context): array
    {
        $context = ['process' => $process] + $context;
        foreach ($settings['matrix'] ?? [] as $index => $path) {
            if ($amount < ($path['min'] ?? 0) || $amount > ($path['max'] ?? PHP_INT_MAX)) {
                continue;
            }
            foreach (self::FILTERS as $field) {
                if (isset($path[$field]) && $path[$field] !== ($context[$field] ?? null)) {
                    continue 2;
                }
            }
            $route = [];
            $substitutes = [];
            foreach ($path['stages'] as $stage) {
                $route[] = (int) $stage['reviewer'];
                $substitutes[] = isset($stage['substitute']) ? (int) $stage['substitute'] : null;
            }

            return ['path' => 'Rule '.($index + 1), 'route' => $route, 'substitutes' => $substitutes, 'context' => $context, 'amount' => $amount];
        }
        $high = in_array($process, ['Flight', 'Rail'], true) && $amount >= $settings['threshold'];
        $key = $high ? 'High' : $process;

        return ['path' => 'Default '.$key, 'route' => array_map('intval', $settings['routes'][$key] ?? []), 'substitutes' => [], 'context' => $context, 'amount' => $amount];
    }
}
