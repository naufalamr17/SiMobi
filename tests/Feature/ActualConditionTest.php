<?php

use Illuminate\Support\Facades\DB;

test('approved FPD actuals exclude duplicate tickets and reimbursements and audit corrections', function (): void {
    $owner = staffMember(1, ['submit']);
    $finance = staffMember(1, ['actual']);
    $id = assignedTicket($owner, $finance);
    DB::table('documents')->where('id', $id)->update(['type' => 'FPD', 'status' => 'approved', 'assignee' => null]);
    $data = ['revision' => 1, 'destination' => 'Site', 'start' => '2027-01-01', 'end' => '2027-01-03', 'transport' => 500000, 'pocket' => 100000, 'meals' => 50000, 'reimbursement' => 60000, 'entertainment' => 0, 'hotel' => 0, 'ticket_included' => 1, 'meal_included' => 1, 'remarks' => 'Verified'];
    $this->actingAs($owner)->post('/tasks/'.fixtureKey('documents', 1).'/actual', $data)->assertForbidden();
    $this->actingAs($finance)->get('/tasks/'.fixtureKey('documents', 1))->assertOk()->assertSee('Record actual condition');
    $this->post('/tasks/'.fixtureKey('documents', 1).'/actual', $data)->assertRedirect();
    $this->assertDatabaseHas('documents', ['actual_price' => 160000, 'revision' => 2]);
    $this->post('/tasks/'.fixtureKey('documents', 1).'/actual', $data)->assertConflict();
    $this->post('/tasks/'.fixtureKey('documents', 1).'/actual', array_replace($data, ['revision' => 2, 'pocket' => 120000, 'remarks' => 'Correction']))->assertRedirect();
    $this->assertDatabaseHas('documents', ['actual_price' => 180000, 'revision' => 3]);
    $this->assertDatabaseHas('audits', ['event' => 'fpd.actual']);
});
