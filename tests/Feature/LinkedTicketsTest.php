<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('return and replacement keep the traveler and stale refund retries cannot duplicate tickets', function (): void {
    Storage::fake('local');
    $owner = staffMember(1, ['submit', 'admin', 'activate']);
    $agent = staffMember(1, ['approve', 'issue']);
    $this->actingAs($owner)->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($agent->id))->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    $id = assignedTicket($owner, $agent);
    DB::table('documents')->where('id', $id)->update(['type' => 'Flight', 'status' => 'issued', 'assignee' => null]);
    $data = ['revision' => 1, 'kind' => 'return', 'origin' => 'A', 'destination' => 'B', 'depart' => '2027-01-01T10:00', 'arrive' => '2027-01-01T11:00', 'zone' => 'Asia/Jakarta', 'arrival_zone' => 'Asia/Jakarta', 'quote' => 80000, 'reason' => 'Change', 'carrier' => 'Sample', 'proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')];
    $this->post('/tasks/'.fixtureKey('documents', 1).'/link', $data)->assertRedirect();
    $this->post('/tasks/'.fixtureKey('documents', 1).'/link', $data)->assertConflict();
    $data['kind'] = 'replacement';
    $this->actingAs($agent)->post('/tasks/'.fixtureKey('documents', 1).'/link', $data)->assertRedirect();
    $this->post('/tasks/'.fixtureKey('documents', 1).'/link', $data)->assertConflict();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 1), 'status' => 'replaced']);
    $this->assertDatabaseHas('documents', ['parent_id' => fixtureKey('documents', 1), 'is_return' => 1, 'status' => 'pending']);
    $this->assertDatabaseCount('documents', 3);
    expect(DB::table('documents')->distinct()->count('participant'))->toBe(1);
});
