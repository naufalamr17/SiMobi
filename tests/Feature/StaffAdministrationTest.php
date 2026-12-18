<?php

use Illuminate\Support\Facades\DB;

test('company-wide administrators grant verified employee access without self promotion or cross-company changes', function (): void {
    $admin = staffMember(1, ['admin']);
    $staff = staffMember(1, ['submit']);
    $url = '/companies/'.fixtureKey('companies', 1).'/staff';
    $this->actingAs($admin)->get($url)->assertForbidden();
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $this->get($url)->assertOk()->assertSee($staff->email);
    $input = ['email' => $staff->email, 'nik' => '002', 'permissions' => ['submit', 'issue'], 'branches' => 'HO', 'active' => 1, 'reason' => 'Operations'];
    $this->post($url, $input)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('memberships', ['user_id' => $staff->id, 'permissions' => '["submit","issue"]']);
    $this->post('/companies/'.fixtureKey('companies', 2).'/staff', $input)->assertForbidden();
    $this->post($url, array_replace($input, ['email' => $admin->email, 'nik' => '001']))->assertForbidden();
    $this->post($url, array_replace($input, ['permissions' => ['activate']]))->assertForbidden();
    $this->post($url, array_replace($input, ['active' => 0]))->assertRedirect();
    $this->assertDatabaseHas('memberships', ['user_id' => $staff->id, 'active' => 0]);
});
