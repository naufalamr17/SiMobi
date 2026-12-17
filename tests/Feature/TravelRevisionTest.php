<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    $this->owner = staffMember(1, ['submit', 'admin', 'activate']);
    $this->admin = staffMember(1, ['admin']);
    $this->reviewer = staffMember(1, ['approve']);
    $this->senior = staffMember(1, ['approve']);
    $rules = sampleRules($this->reviewer->id);
    $rules['routes']['High'] = [$this->senior->id];
    $this->actingAs($this->owner)->post('/companies/1/rules', $rules)->assertSessionHasNoErrors();
    $this->post('/companies/1/status')->assertSessionHasNoErrors();
    $this->post('/trips', ['company' => 1])->assertRedirect();
    $legs = [];
    foreach (['Flight', 'Rail'] as $type) {
        $leg = (string) Str::uuid();
        $proof = $this->postJson('/trips/1/proof', ['leg' => $leg, 'file' => UploadedFile::fake()->create('proof.pdf', 25, 'application/pdf')])->assertOk()->json('proof');
        $legs[] = ['id' => $leg, 'type' => $type, 'origin' => 'Jakarta', 'destination' => 'Surabaya', 'quote' => 500000, 'proof' => $proof, 'service' => 'Direct', 'gender' => 'Male', 'carrier' => 'Carrier', 'depart' => '2027-01-01T09:00', 'arrive' => '2027-01-01T10:00', 'zone' => 'Asia/Jakarta', 'arrival_zone' => 'Asia/Jakarta'];
    }
    $people = [['id' => (string) Str::uuid(), 'type' => 'Employee', 'nik' => '001', 'legs' => $legs, 'pocket' => true, 'none' => false]];
    $payload = compact('people') + ['start' => '2027-01-01', 'end' => '2027-01-03', 'reason' => 'PerDin', 'purpose' => 'Visit', 'destination' => 'Surabaya'];
    $this->putJson('/trips/1', compact('payload') + ['revision' => 0])->assertOk();
    $confirmation = $this->postJson('/trips/1/submit', ['revision' => 1])->assertOk()->json('confirmation');
    $this->postJson('/trips/1/submit', compact('confirmation') + ['revision' => 1])->assertJsonPath('receipt', 1);
    $people[0]['legs'][0]['quote'] = '1000000';
    $this->proposal = ['record_type' => 'trip', 'record_id' => 1, 'reason' => 'Fare increased', 'revision' => 1, 'proposed' => compact('people')];
});

test('a threshold change reroutes only the affected leg and preserves signed forms', function (): void {
    $this->actingAs($this->reviewer);
    foreach ([1, 2, 3] as $document) {
        $this->post("/tasks/$document", ['revision' => 1, 'decision' => 'approve'])->assertRedirect();
    }
    $this->actingAs($this->owner)->postJson('/api/v2/change-requests', $this->proposal)->assertCreated();
    $this->assertDatabaseHas('documents', ['id' => 3, 'amount' => 500000, 'status' => 'awaiting_ticket']);
    $this->postJson('/api/v2/change-requests/1/decisions', ['decision' => 'approve'])->assertForbidden();
    $this->actingAs($this->admin)->postJson('/api/v2/change-requests/1/decisions', ['decision' => 'reject'])->assertUnprocessable();
    $this->postJson('/api/v2/change-requests/1/decisions', ['decision' => 'approve'])->assertCreated();
    $this->assertDatabaseHas('change_requests', ['id' => 1, 'status' => 'approved']);
    $this->assertDatabaseHas('trips', ['revision' => 2, 'planned' => 1650000]);
    foreach ([1, 2] as $document) {
        $this->assertDatabaseHas('documents', ['id' => $document, 'revision' => 2, 'status' => 'approved']);
    }
    $this->assertDatabaseHas('documents', ['id' => 3, 'revision' => 3, 'amount' => 1000000, 'status' => 'pending', 'assignee' => $this->senior->id]);
    $this->assertDatabaseHas('documents', ['id' => 4, 'revision' => 1, 'status' => 'pending', 'assignee' => $this->reviewer->id]);
    $this->assertDatabaseCount('decisions', 3);
    $this->actingAs($this->reviewer)->post('/tasks/3', ['revision' => 3, 'decision' => 'approve'])->assertForbidden();
    $this->actingAs($this->senior)->post('/tasks/3', ['revision' => 3, 'decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => 3, 'status' => 'awaiting_ticket']);
});

test('changing a quote cannot substitute another employee or smuggle protected fields', function (): void {
    foreach (['nik' => '002', 'type' => 'Guest', 'grade' => 'B', 'branch' => 'HO', 'assignee' => 1] as $key => $value) {
        $proposal = $this->proposal;
        $proposal['proposed']['people'][0][$key] = $value;
        $this->postJson('/api/v2/change-requests', $proposal)->assertUnprocessable();
    }
    $this->assertDatabaseCount('change_requests', 0);
});

test('unchanged browser form values do not open a review', function (): void {
    $input = $this->proposal;
    $person = &$input['proposed']['people'][0];
    $person['pocket'] = '1';
    $person['none'] = '0';
    $person['legs'][0]['quote'] = '500000';
    $this->post('/changes', $input)->assertSessionHasErrors('proposed');
    $this->assertDatabaseCount('change_requests', 0);
});
