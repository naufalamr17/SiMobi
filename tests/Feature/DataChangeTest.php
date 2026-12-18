<?php

use Illuminate\Support\Facades\DB;

test('profile corrections require a separate company admin, stay idempotent and preserve the other profile', function (): void {
    $user = staffMember(1, ['admin', 'submit']);
    staffMember(2, ['submit'], $user);
    $admin = staffMember(1, ['admin']);
    $data = ['record_type' => 'employee', 'record_id' => fixtureKey('employees', 1), 'revision' => 1, 'reason' => 'New phone', 'proposed' => ['phone' => '08111111111']];
    $this->actingAs($user)->get('/profile')->assertOk()->assertSee('EMAS');
    $this->post('/changes', array_replace($data, ['proposed' => ['grade' => 'B']]))->assertSessionHasErrors('proposed');
    $this->post('/changes', $data)->assertRedirect();
    $this->post('/changes', $data)->assertRedirect();
    $this->assertDatabaseCount('change_requests', 1);
    $this->get('/changes')->assertOk()->assertSee('New phone');
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'approve'])->assertForbidden();
    $this->assertDatabaseHas('employees', ['id' => fixtureKey('employees', 1), 'revision' => 1]);
    $this->actingAs($admin)->get('/tasks/changes')->assertOk()->assertSee('New phone');
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'approve'])->assertRedirect();
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'approve'])->assertConflict();
    $this->assertDatabaseHas('employees', ['id' => fixtureKey('employees', 1), 'phone' => '+628111111111', 'revision' => 2]);
    $this->assertDatabaseHas('employees', ['id' => fixtureKey('employees', 2), 'revision' => 1]);
});

test('unrouted changes can be withdrawn and stale decisions preserve source data', function (): void {
    $user = staffMember(1, ['submit']);
    $input = ['record_type' => 'employee', 'record_id' => fixtureKey('employees', 1), 'revision' => 1, 'reason' => 'Move', 'proposed' => ['poh' => 'Jakarta']];
    $this->actingAs($user)->post('/changes', $input)->assertRedirect();
    $this->assertDatabaseHas('change_requests', ['unassigned' => 1]);
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'withdraw'])->assertRedirect();
    $this->post('/changes', $input)->assertRedirect();
    $admin = staffMember(1, ['admin']);
    DB::table('employees')->where('id', fixtureKey('employees', 1))->update(['revision' => 2]);
    $this->actingAs($admin)->post('/changes/'.fixtureKey('change_requests', 2), ['decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('change_requests', ['id' => fixtureKey('change_requests', 2), 'status' => 'needs_revision']);
    $this->assertDatabaseHas('employees', ['id' => fixtureKey('employees', 1), 'poh' => 'Kendari']);
    $this->actingAs($user)->get('/changes')->assertOk()->assertSee('Revise and resubmit');
});
