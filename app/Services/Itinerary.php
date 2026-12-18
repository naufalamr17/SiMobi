<?php

namespace App\Services;

use App\Repositories\Directory;
use App\Repositories\Rules;
use App\Repositories\Trips;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Itinerary
{
    public const REASONS = ['PerDin', 'Cuti Roster', 'Onboarding', 'Onsite', 'Mutasi', 'Terminate'];

    public function __construct(private Directory $directory, private Trips $trips, private Rules $rules, private RuleService $pricing, private ApprovalMatrix $matrix) {}

    public function calculate(object $trip, object $company, object $version): array
    {
        $settings = $version->settings;
        $input = $trip->payload;
        $idr = 'integer|min:0|max:999999999999';
        $data = Validator::make($input, [
            'reason' => 'required|in:'.implode(',', self::REASONS), 'destination' => 'required|string|max:160', 'purpose' => 'required|string|max:1000',
            'start' => 'required|date_format:Y-m-d', 'end' => 'required|date_format:Y-m-d|after_or_equal:start',
            'people' => 'required|array|list|min:1|max:50', 'people.*.id' => 'required|uuid|distinct:strict',
            'people.*.type' => 'required|in:Employee,Guest,Vendor,Onboarding', 'people.*.nik' => 'nullable|string|max:60',
            'people.*.sponsor' => 'nullable|string|max:60', 'people.*.name' => 'nullable|string|max:150', 'people.*.phone' => 'nullable|string|max:35',
            'people.*.organization' => 'nullable|string|max:150', 'people.*.grade' => 'nullable|string|max:80',
            'people.*.pocket' => 'sometimes|boolean', 'people.*.none' => 'sometimes|boolean', 'people.*.meals' => 'nullable|integer|min:0',
            'people.*.advance' => "nullable|$idr", 'people.*.lodging' => 'nullable|in:Hotel,Guest house,Mess,Other',
            'people.*.hotel' => 'nullable|string|max:150', 'people.*.checkin' => 'nullable|date_format:Y-m-d', 'people.*.checkout' => 'nullable|date_format:Y-m-d',
            'people.*.hotel_price' => "nullable|$idr", 'people.*.transport' => 'nullable|in:Public transport,Rental vehicle,Company vehicle,Other',
            'people.*.rental' => "nullable|$idr", 'people.*.leave' => 'nullable|in:Plane,Reimbursement,Non Transportation', 'people.*.proof' => 'nullable|integer',
            'people.*.legs' => 'present|array|list|max:30', 'people.*.legs.*.id' => 'required|uuid|distinct:strict',
            'people.*.legs.*.type' => 'required|in:Flight,Rail', 'people.*.legs.*.origin' => 'required|string|max:120',
            'people.*.legs.*.destination' => 'required|string|max:120', 'people.*.legs.*.carrier' => 'required|string|max:120',
            'people.*.legs.*.depart' => 'required|date_format:Y-m-d\\TH:i', 'people.*.legs.*.arrive' => 'required|date_format:Y-m-d\\TH:i',
            'people.*.legs.*.service' => 'required|in:Direct,Connecting', 'people.*.legs.*.quote' => "required|$idr",
            'people.*.legs.*.reuse_leave' => 'sometimes|boolean', 'people.*.legs.*.remarks' => 'nullable|string|max:500', 'people.*.legs.*.proof' => 'nullable|integer',
            'people.*.legs.*.gender' => 'required|in:Male,Female', 'people.*.legs.*.zone' => 'required|timezone', 'people.*.legs.*.arrival_zone' => 'required|timezone',
        ])->validate();
        $days = (int) CarbonImmutable::parse($data['start'])->diffInDays($data['end']) + 1;
        $documents = [];
        $seen = [];
        $total = 0;
        $business = $data['reason'] === 'PerDin';
        $leave = $data['reason'] === 'Cuti Roster';
        $onboarding = $data['reason'] === 'Onboarding';
        foreach ($data['people'] as $i => $person) {
            $field = "people.$i";
            $external = in_array($person['type'], ['Guest', 'Vendor'], true);
            $this->check($onboarding === ($person['type'] === 'Onboarding') && (! $external || ($business && $settings['external'] !== 'blocked')), "$field.type", 'Traveler type is unavailable under this policy.');
            $employee = $person['type'] === 'Employee';
            $nik = $employee ? ($person['nik'] ?? null) : ($person['sponsor'] ?? $company->nik);
            $staff = $this->directory->employees($company)->where('active', true)->where('nik', $nik)->first();
            $this->check((bool) $staff, "$field.nik", 'Choose an active employee or sponsor within your branch.');
            if ($employee) {
                $this->check(! isset($seen[$staff->id]), "$field.nik", 'Employee already added.');
                $seen[$staff->id] = true;
                $person = array_replace($person, (array) $staff, ['id' => $person['id'], 'employee_id' => $staff->id, 'phone' => $person['phone'] ?? $staff->phone]);
            } else {
                $this->check(! empty($person['name']) && ! empty($person['phone']), "$field.name", 'Enter booking name and phone.');
                $this->check($person['type'] === 'Guest' || ! empty($person['organization']), "$field.organization", 'Organization required.');
                $this->check(! $onboarding || ! empty($person['grade']), "$field.grade", 'Grade required.');
                $person['nik'] = null;
                $person['sponsor'] = $staff->nik;
            }
            $rate = $employee && ($business || $leave) ? $this->pricing->rate($settings, $staff) : null;
            $benefits = $business && $employee && empty($person['none']);
            $mealDays = $benefits ? (int) ($person['meals'] ?? 0) : 0;
            $advance = $benefits ? (int) ($person['advance'] ?? 0) : 0;
            $pocket = $benefits && ! empty($person['pocket']) ? $days * $rate['pocket'] : 0;
            $this->check($mealDays <= $days && (empty($person['pocket']) || ! $mealDays || ! $advance), "$field.meals", 'Check meal days and choose up to two benefits.');
            $meals = $mealDays * ($rate['meal'] ?? 0);
            $payment = $pocket + $meals + $advance;
            if (! $business) {
                foreach (['lodging', 'hotel', 'checkin', 'checkout', 'hotel_price', 'transport', 'rental', 'meals', 'advance', 'pocket', 'none'] as $fieldName) {
                    unset($person[$fieldName]);
                }
            }
            $hotel = ($person['lodging'] ?? null) === 'Hotel';
            $rental = ($person['transport'] ?? null) === 'Rental vehicle';
            $this->check(! $hotel || (! empty($person['hotel']) && ! empty($person['checkin']) && ($person['checkout'] ?? '') > $person['checkin'] && isset($person['hotel_price'])), "$field.hotel", 'Enter hotel, price and a later checkout.');
            $this->check(! $rental || isset($person['rental']), "$field.rental", 'Rental price required.');
            $plan = $pocket + $meals + ($hotel ? $person['hotel_price'] : 0) + ($rental ? $person['rental'] : 0);
            $person['costs'] = compact('days', 'pocket', 'meals', 'advance', 'payment', 'plan', 'rate');
            $items = [];
            if ($business) {
                $this->check($person['legs'] || ! empty($person['transport']), "$field.transport", 'Choose transport or add a leg.');
                if (! $external || $settings['external'] === 'both') {
                    $items[] = ['STPD', 0, null];
                }
                $items[] = ['FPD', $payment, null];
            } elseif ($leave) {
                $this->check($staff->poh && isset($person['leave']), "$field.leave", 'POH and leave transport required.');
                $this->proof($trip, $person, $field);
                $plan = $rate['roster'];
                $items[] = ['Roster', $plan, null];
                $this->check($person['leave'] !== 'Plane' || ! empty($person['legs']), "$field.legs", 'Add the roster flight.');
                $this->check($person['leave'] === 'Plane' || ! $person['legs'], "$field.leave", 'Only Plane allows flight details.');
            } else {
                $this->check(count($person['legs']) > 0, "$field.legs", 'Add travel details.');
            }
            $total += $plan;
            foreach ($person['legs'] as $j => $leg) {
                $key = "$field.legs.$j";
                $this->check(! $leave || $leg['type'] === 'Flight', "$key.type", 'Select a flight for roster leave.');
                $this->check(CarbonImmutable::parse($leg['arrive'], $leg['arrival_zone'])->gt(CarbonImmutable::parse($leg['depart'], $leg['zone'])), "$key.arrive", 'Arrival must follow departure.');
                if ($leave && ! empty($leg['reuse_leave'])) {
                    $leg['proof'] = $person['proof'];
                    $leg['proof_owner'] = $person['id'];
                } else {
                    unset($leg['proof_owner']);
                    $this->proof($trip, $leg, $key);
                }
                $items[] = [$leg['type'], (int) $leg['quote'], $leg];
                $total += $leg['quote'];
            }
            foreach ($items as [$type,$amount,$leg]) {
                $context = ['reason' => $data['reason'], 'traveler' => $person['type'], 'branch' => $staff->branch, 'grade' => $person['grade'] ?? $staff->grade, 'position' => $staff->position, 'sponsor' => $employee ? null : $staff->nik, 'hotel' => $hotel ? 'Yes' : 'No'];
                $approval = $type === 'Roster' ? null : $this->matrix->select($settings, $type, $amount, $context);
                $route = $approval['route'] ?? [];
                $eligible = $this->rules->team($company->id, 'approve', $staff->branch)->except($trip->user_id);
                $this->check(($type === 'Roster' || $route) && ! array_diff([...$route, ...array_filter($approval['substitutes'] ?? [])], $eligible->keys()->all()), "$field.type", "Check assigned reviewers for $type.");
                $documents[] = [
                    'participant' => $person['id'], 'leg' => $leg['id'] ?? null, 'type' => $type, 'branch' => $staff->branch,
                    'traveler' => $person['name'], 'nik' => $person['nik'], 'departure' => isset($leg) ? substr($leg['depart'], 0, 10) : $data['start'],
                    'route' => json_encode($route), 'assignee' => $route[0] ?? null, 'status' => $route ? 'pending' : 'approved',
                    'snapshot' => json_encode(compact('person', 'leg', 'approval') + ['trip' => array_diff_key($data, ['people' => true]), 'region' => $settings['region'], 'rule' => $version->id], JSON_THROW_ON_ERROR), 'amount' => $amount,
                ];
            }
        }

        return compact('documents', 'total');
    }

    private function proof(object $trip, array $item, string $key): void
    {
        $this->check(isset($item['proof']), "$key.proof", 'Upload supporting proof.');
        $file = $this->trips->proof($trip->id, $item['id'], $item['proof']);
        $this->check(Storage::disk('local')->exists($file->path), "$key.proof", 'Upload proof again.');
    }

    private function check(bool $valid, string $key, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }
}
