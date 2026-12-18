<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('stale tab can keep a separate draft with its own authorized proof reference', function (): void {
    Storage::fake('local');
    $owner = staffMember(1, ['submit', 'admin', 'activate']);
    $reviewer = staffMember(1, ['approve']);
    $this->actingAs($owner)->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($reviewer->id))->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertRedirect();
    $this->post('/trips', ['company' => fixtureKey('companies', 1)])->assertRedirect();
    $leg = (string) Str::uuid();
    $proof = $this->postJson('/trips/'.fixtureKey('trips', 1).'/proof', ['leg' => $leg, 'file' => UploadedFile::fake()->create('proof.pdf', 15, 'application/pdf')])->assertOk()->json('proof');
    $payload = ['reason' => 'PerDin', 'destination' => 'First', 'people' => [['id' => (string) Str::uuid(), 'legs' => [['id' => $leg, 'proof' => $proof]]]]];
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 0])->assertOk();
    $payload['destination'] = 'Second';
    $data = compact('payload') + ['revision' => 0];
    $this->putJson('/trips/'.fixtureKey('trips', 1), $data)->assertConflict();
    $this->getJson('/trips/'.fixtureKey('trips', 1).'/session')->assertOk()->assertJsonPath('revision', 1)->assertJsonStructure(['csrf']);
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/copy', $data)->assertOk()->assertJsonPath('url', route('trips.show', fixtureKey('trips', 2)));
    $this->assertDatabaseHas('proofs', ['trip_id' => fixtureKey('trips', 2), 'leg' => $leg]);
    $this->get('/trips/'.fixtureKey('trips', 1))->assertSee('First');
    $this->get('/trips/'.fixtureKey('trips', 2))->assertSee('Second');
    $data['payload']['people'][0]['legs'][0]['id'] = (string) Str::uuid();
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/copy', $data)->assertNotFound();
    $this->actingAs($reviewer)->getJson('/trips/'.fixtureKey('trips', 1).'/session')->assertForbidden();
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/copy', $data)->assertForbidden();
    $this->assertDatabaseCount('trips', 2);
});

test('a roster flight reuses only its own traveler leave proof', function (): void {
    Storage::fake('local');
    $owner = staffMember(1, ['submit', 'admin', 'activate']);
    $reviewer = staffMember(1, ['approve']);
    $this->actingAs($owner)->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($reviewer->id))->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertRedirect();
    $this->post('/trips', ['company' => fixtureKey('companies', 1)])->assertRedirect();
    $person = (string) Str::uuid();
    $proof = $this->postJson('/trips/'.fixtureKey('trips', 1).'/proof', ['leg' => $person, 'file' => UploadedFile::fake()->create('leave.pdf', 10, 'application/pdf')])->assertOk()->json('proof');
    $leg = ['id' => (string) Str::uuid(), 'type' => 'Flight', 'gender' => 'Male', 'quote' => 123, 'carrier' => 'Test', 'origin' => 'Kendari', 'destination' => 'Jakarta', 'depart' => '2027-01-01T12:00', 'arrive' => '2027-01-01T19:00', 'zone' => 'Asia/Makassar', 'arrival_zone' => 'Asia/Jakarta', 'service' => 'Direct', 'reuse_leave' => true];
    $payload = ['reason' => 'Cuti Roster', 'destination' => 'Jakarta', 'purpose' => 'Roster', 'start' => '2027-01-01', 'end' => '2027-01-10', 'people' => [['id' => $person, 'proof' => $proof, 'leave' => 'Plane', 'type' => 'Employee', 'nik' => '001', 'legs' => []]]];
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 0])->assertOk();
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 1])->assertJsonValidationErrors('people.0.legs');
    $payload['people'][0]['legs'][] = $leg;
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 1])->assertOk();
    $confirmation = $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 2])->assertOk()->json('confirmation');
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', compact('confirmation') + ['revision' => 2])->assertJsonPath('receipt', fixtureKey('trips'));
    $this->assertDatabaseCount('proofs', 1);
    $this->actingAs($reviewer)->get('/tasks/'.fixtureKey('documents', 2).'/file/proof')->assertDownload();
    $this->actingAs(staffMember(2, ['reports']))->get('/tasks/'.fixtureKey('documents',2).'/file/proof')->assertNotFound();
});
