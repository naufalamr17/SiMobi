<?php

namespace App\Services;

use App\Repositories\Directory;
use App\Repositories\Notices;
use App\Repositories\Roster;
use App\Repositories\Rules;
use App\Repositories\Trips;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TravelCorrections
{
    public function __construct(private Directory $directory, private Trips $trips, private Rules $rules, private Notices $notices, private NoticeService $notifications) {}

    public function current(string $trip): Collection
    {
        $documents = $this->trips->documents($trip, true);
        $active = $documents->whereNull('parent_id')->values();
        $corrections = $documents->filter(fn (object $doc): bool => str_starts_with($doc->link_type ?? '', 'correction-') && $doc->status !== 'rejected')->keyBy('parent_id');

        return $active->map(function (object $doc) use ($corrections): object {
            while ($doc->status === 'replaced' && $corrections->has($doc->id)) {
                $doc = $corrections[$doc->id];
            }

            return $doc;
        });
    }

    public function request(object $item, object $original, array $replacement): void
    {
        $id = $this->directory->save('documents', $replacement + [
            'trip_id' => $item->trip_id, 'parent_id' => $original->id, 'link_type' => "correction-$item->id",
            'link_reason' => "Change #$item->id", 'is_return' => $original->is_return, 'ticket_reason' => $original->ticket_reason,
        ]);
        $this->notifications->document($item->company_id, $id);
        foreach ($this->rules->team($item->company_id, 'issue', $original->branch)->except($item->user_id) as $user => $name) {
            $this->notices->add($item->company_id, $user, 'Correction requested', (string) $item->id, 'changes.review', ['company' => $item->company_id]);
        }
    }

    public function finish(object $item): string
    {
        $trip = $this->trips->get($item->trip_id, true);
        $documents = $this->trips->documents($trip->id, true)->keyBy('id');
        $corrections = $documents->where('link_type', "correction-$item->id");
        $denied = false;
        $payload = $trip->payload;
        $planned = $trip->planned;
        foreach ($corrections as $doc) {
            $original = $documents[$doc->parent_id];
            if ($doc->status === 'rejected') {
                $denied = true;
                $planned += $this->planned((array) $original) - $this->planned((array) $doc);
                $person = array_search($doc->participant, array_column($payload['people'], 'id'), true);
                $before = decrypt($item->original)['people'][$person] ?? null;
                if ($before && $doc->leg) {
                    $leg = array_search($doc->leg, array_column($payload['people'][$person]['legs'], 'id'), true);
                    $payload['people'][$person]['legs'][$leg] = $before['legs'][$leg];
                } elseif ($before && in_array($doc->type, ['FPD', 'Roster'], true)) {
                    foreach (['none', 'pocket', 'meals', 'advance', 'transport', 'rental', 'hotel', 'lodging', 'hotel_price', 'checkin', 'checkout', 'leave', 'proof'] as $field) {
                        if (array_key_exists($field, $before)) {
                            $payload['people'][$person][$field] = $before[$field];
                        } else {
                            unset($payload['people'][$person][$field]);
                        }
                    }
                }

                continue;
            }
            $valid = $doc->leg ? in_array($doc->status, ['issued', 'complete'], true) && $doc->ticket : in_array($doc->status, ['approved', 'complete'], true);
            if (! $valid || ($original->actual_price !== null && $doc->actual_price === null)) {
                throw ValidationException::withMessages(['decision' => 'Complete the linked approvals, tickets and any posted actual adjustments first.']);
            }
            abort_if($original->status === 'replaced', 409);
            app(Roster::class)->transfer($original, $doc->id);
            $this->directory->save('documents', ['status' => 'replaced', 'revision' => $original->revision + 1], $original->id);
        }
        if ($denied) {
            $this->directory->save('trips', ['payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'planned' => $planned, 'revision' => $trip->revision + 1], $trip->id);

            return 'needs_revision';
        }

        return 'fulfilled';
    }

    public function planned(array $document): int
    {
        if ($document['type'] === 'FPD') {
            return json_decode($document['snapshot'], true)['person']['costs']['plan'];
        }

        return (int) $document['amount'];
    }
}
