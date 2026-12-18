<?php

it('starts each submission with the selected reason and rejects unknown reasons', function (): void {
    $owner = staffMember(1, ['submit']);
    DB::table('companies')->where('id', fixtureKey('companies', 1))->update(['status' => 'active']);
    $this->actingAs($owner)->post('/trips', ['company' => fixtureKey('companies', 1), 'reason' => 'Unexpected'])->assertSessionHasErrors('reason');
    $this->post('/trips', ['company' => fixtureKey('companies', 1), 'reason' => 'Onboarding'])->assertRedirect();
    $this->get('/trips')->assertSee('Onboarding')->assertSee('Continue draft');
    $this->assertDatabaseHas('trips', ['reason' => 'Onboarding', 'company_id' => fixtureKey('companies', 1)]);
});

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('private draft rejects stale tabs and preserves all mixed legs through retry', function (): void {
    Storage::fake('local');
    $staff = staffMember(1, ['submit', 'activate', 'admin']);
    $reviewer = staffMember(1, ['approve']);
    $this->actingAs($staff)->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($reviewer->id))->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    $this->get('/trips')->assertOk();
    $this->post('/trips', ['company' => fixtureKey('companies', 1)])->assertRedirect('/trips/'.fixtureKey('trips', 1));
    $this->get('/trips/'.fixtureKey('trips', 1))->assertOk();
    $people = [];
    foreach (['Employee', 'Guest', 'Vendor'] as $i => $type) {
        $person = ['id' => Str::uuid()->toString(), 'type' => $type, 'nik' => '002', 'name' => 'Shared', 'phone' => '08123456789', 'organization' => 'Supplier', 'legs' => []];
        foreach ($i === 1 ? ['Flight', 'Rail'] : [$i === 0 ? 'Rail' : 'Flight'] as $mode) {
            $leg = Str::uuid()->toString();
            $proof = $this->postJson('/trips/'.fixtureKey('trips', 1).'/proof', ['leg' => $leg, 'file' => UploadedFile::fake()->create('proof.pdf', 50, 'application/pdf')])->assertOk()->json('proof');
            $person['legs'][] = ['id' => $leg, 'type' => $mode, 'quote' => 500000, 'origin' => 'Jakarta', 'destination' => 'Surabaya', 'depart' => '2027-01-01T08:00', 'arrive' => '2027-01-01T10:00', 'zone' => 'Asia/Jakarta', 'arrival_zone' => 'Asia/Jakarta', 'gender' => 'Male', 'carrier' => 'Example', 'service' => 'Direct', 'proof' => $proof];
        }
        $people[] = $person;
    }
    $people[0] += ['pocket' => true, 'meals' => 2, 'lodging' => 'Hotel', 'hotel' => 'Example', 'checkin' => '2027-01-01', 'checkout' => '2027-01-03', 'hotel_price' => 600000, 'transport' => 'Rental vehicle', 'rental' => 200000];
    $payload = ['people' => $people, 'start' => '2027-01-01', 'end' => '2027-01-03', 'purpose' => 'Visit', 'destination' => 'Surabaya', 'reason' => 'PerDin'];
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 0])->assertJsonPath('revision', 1);
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 0])->assertConflict();
    $review = $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 1])->assertOk()->assertJsonPath('total', 3190000);
    $this->assertDatabaseCount('documents', 0);
    foreach ([1, 2] as $attempt) {
        $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 1, 'confirmation' => $review->json('confirmation')])->assertJsonPath('receipt', fixtureKey('trips'));
    }
    $this->assertDatabaseCount('documents', 10);
    $this->assertDatabaseCount('sequences', 2);
    $this->assertDatabaseHas('documents', ['type' => 'FPD', 'amount' => 390000]);
    $this->get('/trips/'.fixtureKey('trips', 1))->assertOk()->assertSee('MLP.FPD');
    $this->actingAs($reviewer)->get('/trips/'.fixtureKey('trips', 1))->assertForbidden();
});

test('no allowance retains booked services and clears daily benefits and advances', function (): void {
    $staff = staffMember(1, ['submit', 'activate', 'admin']);
    $reviewer = staffMember(1, ['approve']);
    $this->actingAs($staff)->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($reviewer->id))->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    $this->post('/trips', ['company' => fixtureKey('companies', 1)])->assertRedirect();
    $person = ['id' => Str::uuid()->toString(), 'type' => 'Employee', 'nik' => '001', 'legs' => [], 'pocket' => true, 'meals' => 2, 'advance' => 100000, 'transport' => 'Rental vehicle', 'rental' => 200000];
    $payload = ['people' => [$person], 'reason' => 'PerDin', 'start' => '2027-01-01', 'end' => '2027-01-03', 'purpose' => 'Visit', 'destination' => 'Surabaya'];
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 0])->assertOk();
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 1])->assertJsonValidationErrors('people.0.meals');
    $payload['people'][0]['none'] = true;
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 1])->assertOk();
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 2])->assertJsonPath('total', 200000)->assertJsonPath('items.1.amount', 0);
});
