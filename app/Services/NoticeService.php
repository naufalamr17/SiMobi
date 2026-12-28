<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\Changes;
use App\Repositories\Directory;
use App\Repositories\Notices;
use App\Repositories\Rules;
use App\Repositories\WorkQueue;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NoticeService
{
    public function __construct(private Notices $outbox, private Rules $rules, private Directory $directory, private WorkQueue $queue, private Changes $changes) {}

    public function document(string $company, string $id): void
    {
        $doc = $this->queue->lock($id);
        $reference = "$id-$doc->revision";
        if ($doc->assignee) {
            $this->outbox->add($company, $doc->assignee, 'Review required', $reference, 'tasks.show', [$id]);
        }
        if ($doc->status === 'issued') {
            foreach ($this->rules->team($company, 'actual', $doc->branch) as $user => $name) {
                $this->outbox->add($company, $user, 'Travel work assigned', $reference, 'tasks.show', [$id]);
            }
        }
    }

    public function approved(object $document, object $trip): void
    {
        $event = "$document->type approval complete";
        $reference = "$document->id-$document->revision";
        $this->outbox->add($trip->company_id, $trip->user_id, $event, $reference, 'trips.show', [$trip->id]);

        $address = trim((string) config('mail.admin_address'));
        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $admin = User::where('email', $address)->first();
        if ($admin?->id === $trip->user_id) {
            return;
        }
        $scope = $admin ? $this->directory->memberships($admin)->get($trip->company_id) : null;
        $user = $scope && in_array('admin', $scope->permissions, true) ? $admin->id : null;
        $this->outbox->add($trip->company_id, $user, $event, $reference, 'tasks.show', [$document->id], $address);
    }

    public function review(object $company, string $id): void
    {
        $item = $this->changes->find($id);
        $reviewers = $this->changes->reviewers($company->id, $item->user_id, $item->employee_id, $item->trip_id);
        foreach ($reviewers as $user) {
            $this->outbox->add($company->id, $user, 'Data change review', (string) $id, 'changes.review', ['company' => $company->id]);
        }
        if ($reviewers->isEmpty()) {
            $backup = $this->rules->current($company)?->settings['backup'] ?? null;
            if ($backup) {
                $this->outbox->add($company->id, null, 'Reviewer needed', (string) $id, 'changes.review', ['company' => $company->id], $backup);
            }
        }
    }

    public function digest(): void
    {
        foreach ($this->outbox->companies() as $company) {
            $version = $this->rules->current($company);
            $time = now($company->timezone);
            if (! $version || $time->format('H:i') < $version->settings['digest']) {
                continue;
            }
            foreach ($this->outbox->flights($company) as $flight) {
                $users = $flight->assignee ? [$flight->assignee] : $this->rules->team($company->id, 'issue', $flight->branch)->keys();
                foreach ($users as $user) {
                    $this->outbox->add($company->id, $user, 'Upcoming flights', $time->toDateString(), 'tasks.index', [
                        'company' => $company->id, 'type' => 'Flight', 'from' => $time->toDateString(), 'to' => $time->copy()->addDays(7)->toDateString(),
                    ]);
                }
            }
        }
    }

    public function deliver(): void
    {
        foreach ($this->outbox->pending() as $notice) {
            try {
                $payload = decrypt($notice->payload);
                $email = $this->recipient($notice, $payload);
                if (! $email) {
                    $this->outbox->finish($notice, 'skipped');

                    continue;
                }
                $subject = "SiMobi · $notice->code · $notice->event";
                $url = route($payload['route'], $payload['parameters']);
                Mail::raw($subject."\n\n".$url, fn (Message $message) => $message->to($email)->subject($subject));
                $this->outbox->finish($notice, 'sent');
            } catch (Throwable $exception) {
                $this->outbox->finish($notice, 'retry');
                logger()->warning('Travel notification deferred', ['notice' => $notice->id, 'exception' => $exception::class]);
            }
        }
    }

    public function recipient(object $notice, array $payload): ?string
    {
        if (! $notice->user_id) {
            return $payload['backup'];
        }
        $user = User::find($notice->user_id);
        if (! $user || ! ($scope = $this->directory->memberships($user)->get($notice->company_id))) {
            return null;
        }
        $route = $payload['route'];
        if ($route === 'tasks.show' && $payload['backup']) {
            return in_array('admin', $scope->permissions, true) && strcasecmp($user->email, $payload['backup']) === 0 ? $user->email : null;
        }
        if ($route === 'tasks.show' && ! $this->queue->visible($user, collect([$scope]))->where('d.id', $payload['parameters'][0])->exists()) {
            return null;
        }
        if ($route === 'tasks.index' && ! $this->queue->filtered($this->queue->visible($user, collect([$scope])), $payload['parameters'])->whereIn('d.status', ['pending', 'awaiting_ticket'])->exists()) {
            return null;
        }
        if ($route === 'changes.review' && $notice->event === 'Correction requested') {
            return in_array('issue', $scope->permissions, true) ? $user->email : null;
        }
        if ($route === 'changes.review' && ! in_array('admin', $scope->permissions, true)) {
            return null;
        }

        return $user->email;
    }
}
