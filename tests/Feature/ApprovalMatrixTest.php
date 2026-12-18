<?php

use App\Services\ApprovalMatrix;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->owner = staffMember(1, ['activate', 'admin', 'submit']);
    $this->operator = staffMember(1, ['admin', 'override']);
    $this->first = staffMember(1, ['approve']);
    $this->second = staffMember(1, ['approve']);
    $this->backup = staffMember(1, ['approve']);
    $this->settings = sampleRules($this->second->id);
    $this->settings['matrix'] = [['process' => 'FPD', 'reason' => 'PerDin', 'branch' => 'HO', 'position' => 'Staff', 'grade' => 'A', 'hotel' => 'Yes', 'traveler' => 'Employee', 'min' => 100000, 'max' => 200000, 'stages' => [['reviewer' => $this->first->id, 'substitute' => $this->backup->id], ['reviewer' => $this->second->id]]]];
    $this->actingAs($this->owner);
});

test('a conditional FPD route can delegate one stage without changing the final signatory or STPD', function (): void {
    $this->post('/companies/'.fixtureKey('companies', 1).'/rules', $this->settings)->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    $this->post('/trips', ['company' => fixtureKey('companies', 1)])->assertRedirect();
    $person = ['id' => (string) Str::uuid(), 'type' => 'Employee', 'nik' => '001', 'pocket' => true, 'transport' => 'Public transport', 'legs' => [], 'lodging' => 'Hotel', 'hotel' => 'Test', 'checkin' => '2027-01-01', 'checkout' => '2027-01-02', 'hotel_price' => 800000];
    $payload = ['people' => [$person], 'start' => '2027-01-01', 'end' => '2027-01-02', 'reason' => 'PerDin', 'destination' => 'Jakarta', 'purpose' => 'Test'];
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 0])->assertOk();
    $confirmation = $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 1])->assertOk()->json('confirmation');
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', compact('confirmation') + ['revision' => 1])->assertOk();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 1), 'type' => 'STPD', 'assignee' => $this->second->id]);
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 2), 'type' => 'FPD', 'assignee' => $this->first->id]);
    $url = '/companies/'.fixtureKey('companies', 1).'/rules/delegate/'.fixtureKey('documents', 2);
    $input = ['revision' => 1, 'reason' => 'Primary away'];
    $this->post($url, $input)->assertForbidden();
    $this->actingAs($this->operator)->get('/companies/'.fixtureKey('companies', 1).'/rules')->assertOk()->assertSee('Assign saved substitute');
    $this->post($url, ['revision' => 1])->assertSessionHasErrors('reason');
    $this->post($url, $input)->assertSessionHasNoErrors();
    $this->post($url, $input)->assertConflict();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 2), 'stage' => 0, 'assignee' => $this->backup->id]);
    $this->actingAs($this->first)->post('/tasks/'.fixtureKey('documents', 2), ['revision' => 2, 'decision' => 'approve'])->assertForbidden();
    $this->actingAs($this->backup)->post('/tasks/'.fixtureKey('documents', 2), ['revision' => 2, 'decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 2), 'stage' => 1, 'assignee' => $this->second->id]);
    $this->actingAs($this->second)->post('/tasks/'.fixtureKey('documents', 2), ['revision' => 3, 'decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 2), 'status' => 'approved']);
    $this->assertDatabaseHas('decisions', ['decision' => 'reassign', 'revision' => 1, 'remarks' => 'Primary away']);
    expect(json_decode(DB::table('documents')->find(fixtureKey('documents', 2))->snapshot, true)['approval']['route'])->toBe([$this->first->id, $this->second->id]);
});

test('conditional routes reject overlap at a shared boundary and unauthorized substitutes', function (): void {
    $data = $this->settings;
    $path = $data['matrix'][0];
    $data['matrix'][] = array_replace($path, ['min' => 200000, 'max' => 300000]);
    $this->post('/companies/'.fixtureKey('companies', 1).'/rules', $data)->assertSessionHasErrors('matrix.1');
    foreach ([$this->second->id, staffMember(2, ['approve'])->id] as $invalid) {
        $data = $this->settings;
        $data['matrix'][0]['stages'][0]['substitute'] = $invalid;
        $this->post('/companies/'.fixtureKey('companies', 1).'/rules', $data)->assertSessionHasErrors('matrix.0.stages');
    }
    $this->assertDatabaseCount('travel_rules', 0);
    $matrix = app(ApprovalMatrix::class);
    expect($matrix->select($this->settings, 'FPD', 99999, $path)['path'])->toBe('Default FPD')
        ->and($matrix->select($this->settings, 'FPD', 100000, $path)['path'])->toBe('Rule 1')
        ->and($matrix->select($this->settings, 'FPD', 200001, $path)['path'])->toBe('Default FPD');
});

test('the draft previews boundary quotes and signatories without publishing', function (): void {
    $this->post('/companies/'.fixtureKey('companies', 1).'/rules', array_replace($this->settings, ['action' => 'preview']))->assertSessionHasNoErrors();
    $this->get('/companies/'.fixtureKey('companies', 1).'/rules')->assertOk()->assertSee('999,999')->assertSee('1,000,000')->assertSee('Rule 1')->assertSee($this->first->name);
    $this->assertDatabaseHas('travel_rules', ['published' => 0]);
});
