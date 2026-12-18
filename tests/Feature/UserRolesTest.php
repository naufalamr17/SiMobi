<?php

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('manages named company roles without accepting extra permissions or changing shared credentials', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $staff = staffMember(1, ['submit']);
    $url = '/companies/'.fixtureKey('companies', 1).'/staff';
    $this->actingAs($staff)->get($url)->assertForbidden();
    $this->actingAs($admin)->get($url)->assertOk()->assertSee('User management')->assertSee('Administrator');
    $this->get($url.'/export')->assertOk()->assertDownload('MLP-users.xlsx');
    $this->get($url.'?new=1')->assertSee('Confirm password')->assertSee('Approver');
    $data = ['email' => $staff->email, 'nik' => '002', 'branches' => 'HO', 'active' => 1, 'reason' => 'Role change', 'permissions' => ['admin']];
    foreach (['Approver' => ['approve'], 'Creator' => ['submit', 'maintain', 'reports', 'export'], 'User' => ['submit'], 'Administrator' => CompanyPolicy::PERMISSIONS] as $role => $permissions) {
        $this->post($url, $data + compact('role'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('memberships', ['user_id' => $staff->id, 'permissions' => json_encode($permissions)]);
    }
    $this->post($url, $data + ['role' => 'Root'])->assertSessionHasErrors('role');
    $credentials = ['password' => 'test-unique-password', 'password_confirmation' => 'test-unique-password'];
    $this->post($url, $data + $credentials)->assertSessionHasErrors('password');
    expect($staff->fresh()->password)->toBe($staff->password);
    $this->post($url, ['role' => 'User', 'email' => 'worker@example.org', 'nik' => 'N1'] + $credentials + $data)->assertSessionHasErrors('nik');
    app(Directory::class)->save('employees', ['company_id' => fixtureKey('companies', 1), 'nik' => 'N1', 'name' => 'Worker', 'branch' => 'HO', 'organization' => 'Test', 'position' => 'Staff', 'grade' => 'A', 'phone' => '+6281234567890']);
    $this->post($url, ['role' => 'User', 'email' => 'worker@example.org', 'nik' => 'N1'] + $credentials + $data)->assertSessionHasNoErrors();
    expect(Hash::check($credentials['password'], User::whereEmail('worker@example.org')->firstOrFail()->password))->toBeTrue();
});
