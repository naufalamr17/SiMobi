<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('assigned users decide once and issue rail with an explicit zero actual', function (): void {
    Storage::fake('local');
    $owner = staffMember(1, ['submit']);
    $actor = staffMember(1, ['approve', 'issue', 'actual']);
    $outside = staffMember(2, ['approve']);
    $document = assignedTicket($owner, $actor);
    $url = "/tasks/$document";
    $this->actingAs($outside)->get($url)->assertNotFound();
    $this->post($url, ['decision' => 'approve', 'revision' => 1])->assertForbidden();
    $this->actingAs($actor)->get('/tasks?company=1&type=Rail')->assertOk()->assertSee('Passenger');
    $this->get($url)->assertOk();
    $this->post($url, ['decision' => 'reject', 'revision' => 1])->assertSessionHasErrors(['remarks', 'detail']);
    $this->post($url, ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $this->post($url, ['decision' => 'approve', 'revision' => 1])->assertConflict();
    $this->post($url, ['decision' => 'issue', 'revision' => 2, 'ticket' => UploadedFile::fake()->create('rail.pdf', 100, 'application/pdf')])->assertRedirect();
    $this->get('/tasks?status=issued')->assertSee('Passenger');
    $this->post($url, ['decision' => 'actual', 'revision' => 3, 'price' => 0, 'depart' => '2027-01-01 10:00', 'arrive' => '2027-01-01 11:00', 'carrier' => 'Rail', 'condition' => 'used', 'origin' => 'A', 'destination' => 'B'])->assertRedirect();
    $this->assertDatabaseHas('documents', ['actual_price' => 0, 'status' => 'complete']);
    $this->assertDatabaseCount('decisions', 3);
    $this->get('/tasks')->assertDontSee('Passenger');
    $this->actingAs($owner)->get("$url/file/ticket")->assertDownload();
    $this->actingAs($outside)->get("$url/file/ticket")->assertNotFound();
});
