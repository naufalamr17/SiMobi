<?php

use Illuminate\Support\Facades\DB;

test('branch revocation hides previously accessible trips and admin reviews', function (): void {
    $owner = staffMember(1, ['submit']);
    $actor = staffMember(1, ['admin', 'approve']);
    assignedTicket($owner, $actor);
    $data = ['record_type' => 'employee', 'record_id' => fixtureKey('employees', 1), 'revision' => 1, 'reason' => 'Office move', 'proposed' => ['poh' => 'Surabaya']];
    $this->actingAs($owner)->post('/changes', $data)->assertRedirect();
    $this->actingAs($actor)->get('/tasks/changes')->assertSee('Office move');
    DB::table('memberships')->where('company_id', fixtureKey('companies', 1))->update(['branches' => '["Site"]']);
    $this->get('/tasks/changes')->assertDontSee('Office move');
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'approve'])->assertForbidden();
    $this->actingAs($owner)->get('/trips/'.fixtureKey('trips', 1))->assertForbidden();
    $this->get('/api/v2/trips/'.fixtureKey('trips', 1).'/status')->assertForbidden();
    $this->get('/trips')->assertViewHas('trips', fn ($trips) => $trips->total() === 0);
});

test('publication refuses overlapping branch rates and retirement waits for changes', function (): void {
    $admin = staffMember(1, ['admin', 'activate', 'submit']);
    $reviewer = staffMember(1, ['approve']);
    $input = sampleRules($reviewer->id);
    $input['rates'][] = array_replace($input['rates'][0], ['branch' => 'HO']);
    $this->actingAs($admin)->post('/companies/'.fixtureKey('companies', 1).'/rules', $input)->assertSessionHasErrors('rates');
    $this->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($reviewer->id))->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    $this->post('/changes', ['record_type' => 'employee', 'record_id' => fixtureKey('employees', 1), 'revision' => 1, 'reason' => 'Office move', 'proposed' => ['poh' => 'Kendari 2']])->assertRedirect();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasErrors('status');
    $this->assertDatabaseHas('companies', ['id' => fixtureKey('companies', 1), 'status' => 'active']);
});
