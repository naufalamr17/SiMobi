<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Notices;
use App\Repositories\Trips;
use App\Repositories\WorkQueue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Workflow
{
    public function __construct(private Directory $directory, private WorkQueue $queue, private Trips $trips) {}

    public function index(User $user, array $filters, bool $tasks): array
    {
        $companies = $this->directory->memberships($user);
        if (isset($filters['company']) && ! $companies->has($filters['company'])) {
            throw ValidationException::withMessages(['company' => 'Choose an authorized company.']);
        }
        $rows = $this->queue->filtered($this->queue->visible($user, $companies, $tasks), $filters)->paginate(10)->withQueryString();

        return compact('companies', 'rows', 'tasks');
    }

    public function detail(User $user, string $id): array
    {
        $companies = $this->directory->memberships($user);
        $document = $this->queue->visible($user, $companies, false)->where('d.id', $id)->firstOrFail();
        $company = $companies[$document->company_id];
        $snapshot = json_decode($document->snapshot, true);
        $canAct = $this->queue->visible($user, $companies)->where('d.id', $id)->exists();
        $canFinalize = $document->status === 'pending' && $document->user_id !== $user->id && app(CompanyPolicy::class)->canFinalize($company);
        $history = $this->queue->history($id);
        $final = $history->where('decision', 'approve_final')->last();
        $route = json_decode($document->route, true);
        if ($document->status === 'pending') {
            $route[$document->stage] = $document->assignee;
        }
        $reviewers = $this->queue->reviewers($company->id, $route);
        $path = [];
        foreach ($route as $stage => $reviewer) {
            $action = $history->where('stage', $stage)->whereIn('decision', ['approve', 'reject'])->last();
            $current = $document->status === 'pending' && $stage === $document->stage;
            $state = match (true) {
                $final && $stage >= $final->stage => 'Skipped',
                $current => 'Awaiting review',
                $document->status === 'pending' && $stage > $document->stage => 'Next',
                $document->status === 'rejected' && $stage > $document->stage => 'Stopped',
                $action?->decision === 'reject' => 'Rejected',
                (bool) $action => 'Approved',
                default => 'Closed',
            };
            $name = in_array($state, ['Approved', 'Rejected'], true) ? $action->name : ($reviewers[$reviewer]->name ?? 'Unassigned');
            $position = $reviewers[$reviewer]->position ?? '';
            $path[] = compact('name', 'position', 'state', 'current');
        }

        $actions = [];
        if (in_array($document->type, ['Flight', 'Rail'], true) && ! $this->queue->awaitingCorrection($document)) {
            $owner = $document->user_id === $user->id && in_array('submit', $company->permissions, true);
            if ($owner && $document->status === 'rejected' && ! str_starts_with($document->link_type ?? '', 'correction-') && ! $this->queue->linked($id, 'revision')) {
                $actions[] = 'revision';
            }
            if (in_array($document->status, ['issued', 'complete'], true)) {
                if ($owner && ! $document->is_return && in_array($document->reason, ['Cuti Roster', 'PerDin'], true) && ! $this->queue->linked($id, 'return')) {
                    $actions[] = 'return';
                }
                if ($document->type === 'Flight' && in_array('issue', $company->permissions, true)) {
                    $actions[] = 'replacement';
                }
            }
        }

        return compact('document', 'company', 'snapshot', 'canAct', 'canFinalize', 'history', 'actions', 'path');
    }

    public function file(User $user, string $id, string $kind): StreamedResponse
    {
        ['document' => $document,'snapshot' => $snapshot,'company' => $company] = $this->detail($user, $id);
        if ($kind === 'ticket') {
            $path = $document->ticket;
        } else {
            $item = $snapshot['leg'] ?? $snapshot['person'];
            abort_unless(! empty($item['proof']), 404);
            $path = $this->trips->proof($document->trip_id, $item['proof_owner'] ?? $item['id'], $item['proof'])->path;
        }
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        $this->directory->audit($company->id, $user, 'file.download', compact('id', 'kind'));

        return Storage::disk('local')->download($path, "$company->code-$kind-$id.".pathinfo($path, PATHINFO_EXTENSION));
    }

    public function actual(User $user, string $id, array $values): void
    {
        $this->directory->transaction(function () use ($user, $id, $values): void {
            $doc = $this->queue->lock($id);
            $trip = $this->trips->get($doc->trip_id);
            app(CompanyPolicy::class)->require($user, $trip->company_id, 'actual', $doc->branch);
            abort_unless($doc->type === 'FPD' && in_array($doc->status, ['approved', 'complete'], true), 403);
            abort_unless($doc->revision === (int) $values['revision'], 409);
            $values['days'] = (int) CarbonImmutable::parse($values['start'])->diffInDays($values['end']) + 1;
            $total = $values['hotel'] + $values['pocket'] + $values['reimbursement'] + $values['entertainment'];
            if (empty($values['ticket_included'])) {
                $total += $values['transport'];
            }
            if (empty($values['meal_included'])) {
                $total += $values['meals'];
            }
            $this->directory->save('documents', ['actual_price' => $total, 'actual' => json_encode($values), 'status' => 'complete', 'revision' => $doc->revision + 1], $id);
            $this->directory->audit($trip->company_id, $user, 'fpd.actual', ['id' => $id, 'before' => $doc->actual, 'after' => $values]);
        });
    }

    public function decide(User $user, string $id, array $data, bool $ticketOnly = false): array
    {
        return $this->directory->transaction(function () use ($user, $id, $data, $ticketOnly): array {
            $current = $this->queue->lock($id);
            abort_if($ticketOnly && ! in_array($current->type, ['Flight', 'Rail'], true), 404);
            $companies = $this->directory->memberships($user);
            $trip = $this->trips->get($current->trip_id);
            abort_unless($companies->has($trip->company_id), 403);
            abort_unless($current->revision === (int) $data['revision'], 409);
            $decision = $data['decision'];
            $final = $decision === 'approve_final';
            $document = $this->queue->visible($user, $companies, ! $final)->where('d.id', $id)->first();
            abort_unless($document, 403);
            if ($final) {
                abort_unless($document->status === 'pending' && $trip->user_id !== $user->id && app(CompanyPolicy::class)->canFinalize($companies[$trip->company_id]), 403);
                if (blank($data['remarks'] ?? null)) {
                    throw ValidationException::withMessages(['remarks' => 'Explain why the remaining stages should be skipped.']);
                }
            }
            $route = json_decode($document->route, true);
            $update = ['revision' => $current->revision + 1, 'assignee' => null];
            if ($document->status === 'pending' && in_array($decision, ['approve', 'approve_final', 'reject'], true)) {
                $next = $document->stage + 1;
                if ($decision === 'reject') {
                    $update['status'] = 'rejected';
                } elseif (! $final && isset($route[$next])) {
                    $update['status'] = 'pending';
                    $update['stage'] = $next;
                    $update['assignee'] = $route[$next];
                } else {
                    $update['status'] = in_array($document->type, ['Flight', 'Rail'], true) ? 'awaiting_ticket' : 'approved';
                }
            } elseif ($document->status === 'awaiting_ticket' && $decision === 'issue') {
                $update['ticket'] = $data['ticket']->store("companies/$document->company_id/issued/$id", 'local') ?: abort(503);
                $update['status'] = 'issued';
            } elseif ($document->status === 'issued' && $decision === 'actual') {
                $update['actual_price'] = $data['price'];
                $update['actual'] = json_encode($data);
                $update['status'] = 'complete';
            } else {
                abort(403);
            }
            $this->directory->save('documents', $update, $id);
            $notices = app(NoticeService::class);
            if (in_array($update['status'], ['approved', 'awaiting_ticket'], true)) {
                $notices->approved($document, $trip);
            } else {
                $notices->document($document->company_id, $id);
            }
            if (in_array($decision, ['reject', 'issue'], true)) {
                app(Notices::class)->add($document->company_id, $trip->user_id, 'Travel update', "$id-$document->revision", 'trips.show', [$trip->id]);
            }
            $this->directory->save('decisions', [
                'document_id' => $id, 'user_id' => $user->id, 'revision' => $document->revision, 'stage' => $document->stage,
                'decision' => $decision, 'actor_name' => $user->name, 'remarks' => $data['remarks'] ?? null, 'detail' => $data['detail'] ?? null,
            ]);
            $audit = compact('id', 'update');
            if ($final) {
                $audit['reason'] = $data['remarks'];
                $audit['skipped'] = array_slice($route, $document->stage);
            }
            $this->directory->audit($document->company_id, $user, 'document.'.$decision, $audit);

            return ['id' => $id, 'decision' => $decision, 'status' => $update['status'], 'revision' => $update['revision']];
        });
    }
}
