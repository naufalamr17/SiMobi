<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Rules;
use Illuminate\Validation\ValidationException;

class RuleService
{
    public function __construct(private Directory $directory, private CompanyPolicy $policy, private Rules $rules) {}

    public function page(User $user, int $id): array
    {
        $company = $this->policy->require($user, $id, 'admin');
        $versions = $this->rules->versions($id);
        $approvers = $this->rules->team($id, 'approve');

        return compact('company', 'versions', 'approvers');
    }

    public function publish(User $user, int $id, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $data): void {
            $company = $this->directory->company($id);
            $this->policy->require($user, $id, 'admin');
            $publish = $data['action'] === 'publish';
            $versions = $this->rules->versions($id);
            if ($publish && $versions->contains(fn (object $row) => $row->published && $row->effective === $data['effective'])) {
                throw ValidationException::withMessages(['effective' => 'A version already starts on this date.']);
            }
            foreach ($data['routes'] as $path) {
                if (count(array_unique($path)) !== count($path)) {
                    throw ValidationException::withMessages(['routes' => 'A reviewer may appear only once per route.']);
                }
            }
            $seen = [];
            foreach ($data['rates'] as $rate) {
                foreach ($seen[$rate['grade']] ?? [] as $previous) {
                    $sameBranch = $rate['branch'] === $previous['branch'] || in_array('*', [$rate['branch'], $previous['branch']], true);
                    $samePoh = $rate['poh'] === $previous['poh'] || in_array('*', [$rate['poh'], $previous['poh']], true);
                    if ($sameBranch && $samePoh) {
                        throw ValidationException::withMessages(['rates' => 'Overlapping rates for the same grade, branch and POH.']);
                    }
                }
                $seen[$rate['grade']][] = $rate;
            }
            $existing = $versions->firstWhere('published', 1);
            if ($existing && $existing->settings['prefix'] !== $data['prefix']) {
                throw ValidationException::withMessages(['prefix' => 'Published prefixes are locked.']);
            }
            $key = $this->directory->save('travel_rules', [
                'company_id' => $id, 'user_id' => $user->id, 'effective' => $data['effective'], 'settings' => json_encode($data), 'published' => $publish,
            ]);
            $this->directory->audit($id, $user, 'rules.saved', compact('key', 'publish'));
        });
    }

    public function toggle(User $user, int $id): void
    {
        $this->directory->transaction(function () use ($user, $id): void {
            $company = $this->directory->company($id);
            $this->policy->require($user, $id, 'activate');
            $status = $company->status === 'active' ? 'retired' : 'active';
            $version = $this->rules->current($company);
            if ($status === 'retired' && $this->rules->openWork($id)) {
                throw ValidationException::withMessages(['status' => 'Resolve open tasks before retirement.']);
            }
            if ($status === 'active') {
                if (! $version || collect($version->settings['routes'])->flatten()->diff($this->rules->team($id, 'approve')->keys())->isNotEmpty()) {
                    throw ValidationException::withMessages(['status' => 'Publish current rates and assign active reviewers first.']);
                }
            }
            $this->directory->save('companies', compact('status'), $id);
            $this->directory->audit($id, $user, 'company.status', compact('status'));
        });
    }

    public function rate(array $settings, object $employee): array
    {
        $matches = collect($settings['rates'])->filter(fn (array $rate) => $rate['grade'] === $employee->grade
            && in_array($rate['branch'], ['*', $employee->branch], true) && in_array($rate['poh'], ['*', $employee->poh], true));
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['rates' => "Check the rate for $employee->grade at $employee->branch."]);
        }

        return $matches->first();
    }

    public function route(array $settings, string $type, int $amount): array
    {
        $high = in_array($type, ['Flight', 'Rail'], true) && $amount >= $settings['threshold'];

        return array_map('intval', $settings['routes'][$high ? 'High' : $type]);
    }
}
