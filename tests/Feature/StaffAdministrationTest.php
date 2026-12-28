<?php

use Illuminate\Support\Facades\DB;

test('company-wide administrators grant verified employee access without self promotion or cross-company changes', function (): void {
    $admin = staffMember(1, ['admin']);
    $staff = staffMember(1, ['submit']);
    $url = '/companies/' . fixtureKey('companies', 1) . '/staff';
    $this->actingAs($admin)->get($url)->assertForbidden();
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $this->get($url)->assertOk()->assertSee($staff->email);
    $input = ['email' => $staff->email, 'nik' => '002', 'role' => 'Operations', 'branches' => 'HO', 'active' => 1, 'reason' => 'Operations'];
    $this->post($url, $input)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('memberships', ['user_id' => $staff->id, 'permissions' => '["issue","actual","reports","export"]']);
    $this->post('/companies/' . fixtureKey('companies', 2) . '/staff', $input)->assertForbidden();
    $this->post($url, array_replace($input, ['email' => $admin->email, 'nik' => '001']))->assertForbidden();
    $this->post($url, array_replace($input, ['role' => 'Administrator']))->assertForbidden();
    $this->post($url, array_replace($input, ['active' => 0]))->assertRedirect();
    $this->assertDatabaseHas('memberships', ['user_id' => $staff->id, 'active' => 0]);
});

it('lists only authorized companies and branches in the shared tables', function (): void {
    $admin = staffMember(1, ['admin', 'maintain']);
    staffMember(2, ['admin', 'maintain'], $admin);
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $first = staffMember(1, ['submit']);
    $second = staffMember(2, ['submit']);
    $company = fixtureKey('companies', 2);
    $this->actingAs($admin)->get('/users')->assertOk()->assertSee($first->email)->assertSee($second->email);
    $this->get("/users?company=$company")->assertSee($second->email)->assertDontSee($first->email);
    $this->get("/staff?company=$company")->assertRedirect(route('workspace.users.index', ['company' => $company]));
    $this->get('/employees')->assertSee($first->name)->assertSee($second->name)->assertDontSee('<details class="card"', false);
    $this->get("/employees?company=$company")->assertSee($second->name)->assertDontSee($first->name);
    $this->get('/history')->assertSee($first->name)->assertSee($second->name);
    $this->get("/history?company=$company")->assertSee($second->name)->assertDontSee($first->name);
    $this->get('/dashboard')->assertSee('href="' . route('workspace.users.index') . '"', false);
    DB::table('memberships')->where('user_id', $admin->id)->where('company_id', $company)->update(['branches' => '["Other"]']);
    $this->get('/employees')->assertSee($first->name)->assertDontSee($second->name);
    $this->get("/users?company=$company")->assertForbidden();
    $this->get("/history?company=$company")->assertForbidden();
    $this->get('/employees?edit=' . DB::table('memberships')->where('user_id', $second->id)->value('employee_id'))->assertNotFound();
    $this->get('/users?company=' . fake()->uuid())->assertForbidden();
});
