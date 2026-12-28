<?php

it('shows the ordered reviewers and moves the open step after approval', function (): void {
    $owner = staffMember(1, ['submit']);
    $first = staffMember(1, ['approve']);
    $last = staffMember(1, ['approve']);
    $ticket = assignedTicket($owner, $first);
    DB::table('documents')->where('id', $ticket)->update(['route' => json_encode([$first->id, $last->id])]);
    $url = "/tasks/$ticket";
    $this->actingAs($owner)->get($url)->assertOk()->assertSeeInOrder(['Approval path', 'Awaiting review', $first->name, 'Next', $last->name]);
    $this->actingAs($first)->post($url, ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $this->actingAs($last)->get($url)->assertOk()->assertSeeInOrder(['Approval path', 'Approved', $first->name, 'Awaiting review', $last->name]);
});

use App\Policies\CompanyPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
    $this->actingAs($actor)->get('/tasks?company='.fixtureKey('companies', 1).'&type=Rail')->assertOk()->assertSee('Passenger');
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

test('requesters see the assigned reviewer while only the current reviewer can decide', function (): void {
    $owner = staffMember(1, ['admin', 'reports', 'approve', 'submit']);
    $reviewer = staffMember(1, ['approve']);
    $ticket = assignedTicket($owner, $reviewer);
    $this->actingAs($owner)->get('/records')->assertOk()->assertSee($reviewer->name);
    $this->get('/tasks?status=pending')->assertSee('My Approvals')->assertDontSee('Passenger');
    $this->get("/tasks/$ticket")->assertSee('A separate reviewer must decide it.')->assertDontSee('value="approve"', false);
    $this->post("/tasks/$ticket", ['revision' => 1, 'decision' => 'approve'])->assertForbidden();
    $this->actingAs($reviewer)->get('/tasks?status=pending')->assertSee('Assigned to you')->assertSee('Passenger');
    $this->get("/tasks/$ticket")->assertSee('value="approve"', false);
});

it('lets an administrator close a pending route with a reason and hands the flight to booking', function (): void {
    $owner = staffMember(1, ['submit']);
    $first = staffMember(1, ['approve']);
    $second = staffMember(1, ['approve']);
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $operator = staffMember(1, ['issue']);
    $id = assignedTicket($owner, $first);
    DB::table('documents')->where('id', $id)->update(['type' => 'Flight', 'route' => json_encode([$first->id, $second->id])]);
    $url = "/tasks/$id";
    $input = ['decision' => 'approve_final', 'revision' => 1, 'remarks' => 'Urgent departure'];
    $this->actingAs($first)->post($url, $input)->assertForbidden();
    $this->actingAs($admin)->get('/records?status=pending')->assertSee('Passenger');
    $this->get($url)->assertSee('Approve and finish')->assertDontSee('value="approve"', false);
    $this->post($url, ['remarks' => ' '] + $input)->assertSessionHasErrors('remarks');
    $this->post($url, ['decision' => 'approve'] + $input)->assertForbidden();
    $this->post($url, $input)->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => $id, 'status' => 'awaiting_ticket', 'assignee' => null, 'revision' => 2]);
    $this->assertDatabaseHas('decisions', ['document_id' => $id, 'user_id' => $admin->id, 'decision' => 'approve_final', 'remarks' => 'Urgent departure']);
    $this->post($url, $input)->assertConflict();
    $this->actingAs($operator)->get('/tasks')->assertSee('Passenger');
    $this->get($url)->assertSee('Issue ticket')->assertSee('Skipped')->assertSee('Urgent departure');
    $this->actingAs($second)->get('/tasks')->assertDontSee('Passenger');
});

it('rejects final approval on own requests and outside the administrator branch', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $reviewer = staffMember(1, ['approve']);
    $id = assignedTicket($admin, $reviewer);
    $input = ['decision' => 'approve_final', 'revision' => 1, 'remarks' => 'Urgent'];
    $this->actingAs($admin)->post("/tasks/$id", $input)->assertForbidden();
    $id = assignedTicket(staffMember(1, ['submit']), $reviewer);
    DB::table('documents')->where('id', $id)->update(['type' => 'STPD', 'branch' => 'Site']);
    $this->post("/tasks/$id", $input)->assertForbidden();
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $this->post("/tasks/$id", $input)->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => $id, 'status' => 'approved', 'assignee' => null]);
});
