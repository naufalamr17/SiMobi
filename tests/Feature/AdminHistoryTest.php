<?php

use App\Policies\CompanyPolicy;
use Illuminate\Support\Facades\DB;

it('limits activity, deletion and recovery to company administrators and preserves other memberships', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $user = staffMember(1, ['submit']);
    staffMember(2, ['submit'], $user);
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $id = DB::table('memberships')->where('user_id', $user->id)->where('company_id', fixtureKey('companies', 1))->value('id');
    $url = '/companies/'.fixtureKey('companies', 1)."/records/memberships/$id";
    $reason = ['reason' => 'Wrong link'];
    $this->actingAs($user)->get('/dashboard')->assertOk();
    $this->get('/companies/'.fixtureKey('companies', 1).'/history')->assertForbidden();
    $this->delete($url, $reason)->assertForbidden();
    $this->actingAs($admin)->get('/companies/'.fixtureKey('companies', 1).'/history')->assertOk()->assertSee('Activity Dashboard');
    $this->get('/companies/'.fixtureKey('companies', 2).'/history')->assertForbidden();
    $this->delete($url)->assertSessionHasErrors('reason');
    $this->delete('/companies/'.fixtureKey('companies', 1).'/records/documents/'.fake()->uuid(), $reason)->assertNotFound();
    $this->delete($url, $reason)->assertRedirect();
    $this->assertDatabaseHas('memberships', ['id' => $id, 'active' => false]);
    $this->assertDatabaseHas('memberships', ['user_id' => $user->id, 'company_id' => fixtureKey('companies', 2), 'active' => true]);
    $this->get('/companies/'.fixtureKey('companies', 1).'/history?deleted=1')->assertSee('Restore')->assertSee('Wrong link');
    $audit = DB::table('audits')->where('event', 'memberships.deleted')->value('id');
    $undo = '/companies/'.fixtureKey('companies', 1)."/history/$audit/undo";
    $this->actingAs($user)->post($undo, $reason)->assertForbidden();
    $this->actingAs($admin)->post($undo, $reason)->assertRedirect();
    $this->post($undo, $reason)->assertConflict();
    $this->assertDatabaseHas('memberships', ['id' => $id, 'active' => true, 'deleted_at' => null]);
});

it('reverts employee edits once and refuses to overwrite a newer edit', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $staff = staffMember(1, ['submit']);
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $id = DB::table('memberships')->where('user_id', $staff->id)->value('employee_id');
    $row = (array) DB::table('employees')->find($id);
    $url = '/companies/'.fixtureKey('companies', 1)."/employees/$id";
    $this->actingAs($admin)->post($url, ['name' => 'Edited'] + $row)->assertSessionHasNoErrors();
    $audit = DB::table('audits')->where('event', 'employees.edited')->value('id');
    $this->post('/companies/'.fixtureKey('companies', 1)."/history/$audit/undo", ['reason' => 'Typo'])->assertRedirect();
    $this->assertDatabaseHas('employees', ['id' => $id, 'name' => $staff->name, 'revision' => 3]);
    $this->post($url, ['name' => 'Second'] + $row)->assertSessionHasNoErrors();
    $audit = DB::table('audits')->where('event', 'employees.edited')->max('id');
    $this->post($url, ['name' => 'Third'] + $row)->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1)."/history/$audit/undo", ['reason' => 'Old'])->assertConflict();
    $this->assertDatabaseHas('employees', ['id' => $id, 'name' => 'Third']);
});
