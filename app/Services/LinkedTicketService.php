<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Roster;
use App\Repositories\Rules;
use App\Repositories\Trips;
use App\Repositories\WorkQueue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LinkedTicketService
{
    public function __construct(private Directory $directory, private WorkQueue $queue, private Trips $trips, private CompanyPolicy $policy, private Rules $rules, private ApprovalMatrix $matrix) {}

    public function create(User $user, string $id, array $data): string
    {
        return $this->directory->transaction(function () use ($user, $id, $data): string {
            $original = $this->queue->lock($id);
            $trip = $this->trips->get($original->trip_id, true);
            $kind = $data['kind'];
            $replacement = $kind === 'replacement';
            $company = $this->policy->require($user, $trip->company_id, $replacement ? 'issue' : 'submit', $original->branch);
            abort_unless($company->status === 'active' && ($replacement || $trip->user_id === $user->id), 403);
            abort_unless(in_array($original->type, ['Flight', 'Rail'], true), 403);
            abort_unless($original->revision === (int) $data['revision'], 409);
            abort_if($this->queue->awaitingCorrection($original) || ($kind === 'revision' && str_starts_with($original->link_type ?? '', 'correction-')), 409);
            $reason = $original->ticket_reason ?? $trip->reason;
            $issued = in_array($original->status, ['issued', 'complete'], true);
            $valid = match ($kind) {
                'replacement' => $issued && $original->type === 'Flight',
                'return' => $issued && in_array($reason, ['PerDin', 'Cuti Roster'], true) && ! $original->is_return,
                'revision' => $original->status === 'rejected',
            };
            abort_unless($valid, 403);
            abort_if($this->queue->linked($id, $kind), 409);
            $version = $this->rules->current($company);
            abort_unless($version, 409);
            $snapshot = json_decode($original->snapshot, true);
            if ($kind === 'return' && $reason === 'Cuti Roster') {
                $reason = 'Onsite';
            }
            $person = $snapshot['person'] ?? [];
            $context = ['reason' => $reason, 'branch' => $original->branch] + ($snapshot['approval']['context'] ?? []) + ['traveler' => $person['type'] ?? 'Employee', 'position' => $person['position'] ?? null, 'grade' => $person['grade'] ?? null, 'sponsor' => $person['sponsor'] ?? null];
            $snapshot['approval'] = $this->matrix->select($version->settings, $original->type, (int) $data['quote'], $context);
            $route = $snapshot['approval']['route'];
            $eligible = $this->rules->team($company->id, 'approve', $original->branch)->except($trip->user_id);
            if (! $route || array_diff([...$route, ...array_filter($snapshot['approval']['substitutes'])], $eligible->keys()->all())) {
                throw ValidationException::withMessages(['quote' => 'Review the approval route.']);
            }
            if (! CarbonImmutable::parse($data['arrive'], $data['arrival_zone'])->gt(CarbonImmutable::parse($data['depart'], $data['zone']))) {
                throw ValidationException::withMessages(['arrive' => 'Arrival must follow departure.']);
            }
            $uuid = Str::uuid()->toString();
            $file = $data['proof'];
            $path = $file->store("companies/$company->id/trips/$trip->id", 'local') ?: abort(503);
            $proof = $this->directory->save('proofs', ['leg' => $uuid, 'trip_id' => $trip->id, 'path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 240)]);
            $snapshot['leg'] = array_replace($snapshot['leg'], collect($data)->except(['kind', 'reason', 'revision', 'proof'])->all(), ['proof' => $proof, 'id' => $uuid]);
            unset($snapshot['leg']['proof_owner'],$snapshot['leg']['reuse_leave']);
            $snapshot['rule'] = $version->id;
            $new = $this->directory->save('documents', [
                'trip_id' => $trip->id, 'type' => $original->type, 'branch' => $original->branch, 'participant' => $original->participant, 'leg' => $uuid,
                'traveler' => $original->traveler, 'nik' => $original->nik, 'amount' => $data['quote'], 'departure' => substr($data['depart'], 0, 10),
                'route' => json_encode($route), 'assignee' => $route[0], 'snapshot' => json_encode($snapshot), 'parent_id' => $id, 'link_type' => $kind,
                'ticket_reason' => $reason, 'is_return' => $original->is_return || $kind === 'return', 'link_reason' => $data['reason'],
            ]);
            if ($replacement) {
                app(Roster::class)->transfer($original, $new);
                $this->directory->save('documents', ['status' => 'replaced', 'revision' => $original->revision + 1], $id);
            }
            $this->directory->save('trips', ['revision' => $trip->revision + 1, 'planned' => $trip->planned + $data['quote'] - ($kind === 'return' ? 0 : $original->amount)], $trip->id);
            $this->directory->audit($company->id, $user, 'ticket.'.$kind, compact('id', 'new', 'reason'));

            app(NoticeService::class)->document($company->id, $new);

            return $new;
        });
    }
}
