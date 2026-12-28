<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Rules;
use App\Repositories\Trips;
use App\Repositories\WorkQueue;
use Illuminate\Validation\ValidationException;

class RuleService
{
    public function __construct(private Directory $directory, private CompanyPolicy $policy, private Rules $rules, private ApprovalMatrix $matrix) {}

    public function page(User $user, string $id): array
    {
        $company = $this->policy->require($user, $id, 'admin');
        $versions = $this->rules->versions($id);
        $approvers = $this->rules->team($id, 'approve');
        $names = $this->directory->staff($id)->pluck('name', 'user_id');

        $pending = collect();
        if ($this->policy->allows($company, 'override')) {
            $pending = $this->rules->pending($company)->filter(function (object $document) use ($user): bool {
                $document->substitute = $this->substitute($document);

                return $document->substitute && ! in_array($user->id, [$document->user_id, $document->substitute], true);
            });
        }

        $latest = $versions->sortByDesc('id')->first();
        $examples = [];
        if ($latest && ! $latest->published) {
            $settings = $latest->settings;
            $threshold = (int) $settings['threshold'];
            foreach (['Flight', 'Rail'] as $process) {
                foreach (array_unique([max(0, $threshold - 1), $threshold, $threshold + 1]) as $amount) {
                    $examples[] = $this->matrix->select($settings, $process, $amount, ['reason' => 'PerDin', 'traveler' => 'Employee']);
                }
            }
            foreach ($settings['matrix'] ?? [] as $path) {
                $examples[] = $this->matrix->select($settings, $path['process'], (int) ($path['min'] ?? 0), array_diff_key($path, ['stages' => true]));
            }
        }

        $templates = $this->rules->templates($company->id);

        return compact('company', 'versions', 'approvers', 'pending', 'examples', 'templates', 'latest', 'names');
    }

    private function substitute(object $document): ?string
    {
        $approval = json_decode($document->snapshot, true)['approval'] ?? null;
        $substitute = $approval['substitutes'][$document->stage] ?? null;

        return $substitute && $document->assignee === ($approval['route'][$document->stage] ?? null) ? $substitute : null;
    }

    public function delegate(User $user, string $company, string $id, array $data): void
    {
        $this->directory->transaction(function () use ($user, $company, $id, $data): void {
            $document = app(WorkQueue::class)->lock($id);
            $trip = app(Trips::class)->get($document->trip_id);
            abort_unless($company === $trip->company_id, 404);
            $this->policy->require($user, $company, 'admin');
            $this->policy->require($user, $company, 'override', $document->branch);
            abort_unless($document->status === 'pending' && (int) $data['revision'] === $document->revision, 409);
            $substitute = $this->substitute($document);
            abort_unless($substitute && ! in_array($user->id, [$trip->user_id, $substitute], true) && $this->rules->team($company, 'approve', $document->branch)->except($trip->user_id)->has($substitute), 403);
            $reviewers = app(WorkQueue::class)->reviewers($company, [$document->assignee, $substitute]);
            $previous = $reviewers[$document->assignee]->name ?? 'Unavailable';
            $this->directory->save('decisions', ['document_id' => $id, 'user_id' => $user->id, 'stage' => $document->stage, 'revision' => $document->revision,
                'decision' => 'reassign', 'remarks' => $data['reason'], 'detail' => "$previous → ".$reviewers[$substitute]->name]);
            $this->directory->save('documents', ['assignee' => $substitute, 'revision' => $document->revision + 1], $id);
            $this->directory->audit($company, $user, 'document.reassigned', ['previous' => $document->assignee, 'next' => $substitute, 'document' => $id, 'stage' => $document->stage] + $data);
            app(NoticeService::class)->document($company, $id);
        });
    }

    public function publish(User $user, string $id, array $data): void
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
            $this->matrix->validate($id, $data['matrix'] ?? []);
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

    public function toggle(User $user, string $id): void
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
                $this->matrix->validate($id, $version?->settings['matrix'] ?? []);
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
        return $this->matrix->select($settings, $type, $amount, [])['route'];
    }
}
