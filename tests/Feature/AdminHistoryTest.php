<?php

use App\Policies\CompanyPolicy;
use Illuminate\Support\Facades\DB;

it('returns to My Requests after deleting a draft and handles its old link for the owner only', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $company = fixtureKey('companies');
    DB::table('companies')->where('id', $company)->update(['status' => 'active']);
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $this->actingAs($admin)->post('/trips', compact('company'))->assertRedirect();
    $trip = fixtureKey('trips');
    $url = "/trips/$trip";
    $delete = "/companies/$company/records/trips/$trip";
    $this->get($url)->assertOk()->assertSee($delete);

    $this->from($url)->delete($delete, ['reason' => 'Duplicate draft'])->assertRedirect('/trips');
    $this->get('/trips')->assertOk()->assertSeeText('Draft deleted')->assertDontSee($url);
    $this->get($url)->assertRedirect('/trips')->assertSessionHas('notice');
    $this->getJson("$url/session")->assertNotFound();
    $this->get('/trips/'.fake()->uuid())->assertNotFound();
    $this->actingAs(staffMember(1, ['submit']))->get($url)->assertNotFound();
    $this->actingAs($admin)->get("/companies/$company/history?deleted=1")->assertOk()->assertSeeText('Duplicate draft');
});

it('lets company administrators delete and restore a company while retaining its records', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $staff = staffMember(1, ['submit']);
    staffMember(2, ['submit'], $staff);
    $company = fixtureKey('companies');
    $url = "/companies/$company";
    $delete = "$url/records/companies/$company";
    $reason = ['reason' => 'Company no longer used'];
    $this->actingAs($staff)->delete($delete, $reason)->assertForbidden();
    $this->actingAs($admin)->delete($delete, $reason)->assertForbidden();
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $this->get('/companies')->assertSee($delete);
    $this->delete($delete)->assertSessionHasErrors('reason');
    $this->delete($delete, $reason)->assertRedirect("$url/history?deleted=1");
    expect(DB::table('companies')->where('id', $company)->value('deleted_at'))->not->toBeNull();
    $this->get('/companies')->assertDontSee('Makmur');
    $this->get('/companies?status=deleted')->assertSee('Restore company')->assertSee('Makmur');
    $this->get("$url/history?deleted=1")->assertSee('Companies Deleted')->assertSee('Restore');
    $this->get("$url/staff")->assertForbidden();
    $this->actingAs($staff)->get("$url/history")->assertForbidden();
    $audit = DB::table('audits')->where('event', 'companies.deleted')->value('id');
    $this->post("$url/history/$audit/undo", $reason)->assertForbidden();
    $this->actingAs($admin)->post("$url/history/$audit/undo", $reason)->assertRedirect();
    $this->assertDatabaseHas('companies', ['id' => $company, 'deleted_at' => null]);
    $this->assertDatabaseHas('memberships', ['company_id' => $company, 'user_id' => $staff->id, 'active' => true]);
    $this->get('/companies')->assertSee('Makmur');
    $this->get('/companies?status=deleted')->assertDontSee('Makmur');
});

it('blocks deletion while a company has open travel work', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    assignedTicket(staffMember(1, ['submit']), $admin);
    $company = fixtureKey('companies');
    $this->actingAs($admin)->delete("/companies/$company/records/companies/$company", ['reason' => 'Close'])
        ->assertSessionHasErrors('record');
    $this->assertDatabaseHas('companies', ['id' => $company, 'deleted_at' => null]);
});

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
