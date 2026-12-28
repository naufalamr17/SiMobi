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
    $this->post($url, $data + ['role' => 'Custom'])->assertSessionHasErrors('role');
    $this->post($url, $data)->assertSessionHasErrors('role');
    $credentials = ['password' => 'test-unique-password', 'password_confirmation' => 'test-unique-password'];
    $this->post($url, $data + $credentials + ['role' => 'User'])->assertSessionHasErrors('password');
    expect($staff->fresh()->password)->toBe($staff->password);
    $this->post($url, ['role' => 'User', 'email' => 'worker@example.org', 'nik' => 'N1'] + $credentials + $data)->assertSessionHasErrors('nik');
    app(Directory::class)->save('employees', ['company_id' => fixtureKey('companies', 1), 'nik' => 'N1', 'name' => 'Worker', 'branch' => 'HO', 'organization' => 'Test', 'position' => 'Staff', 'grade' => 'A', 'phone' => '+6281234567890']);
    $this->post($url, ['role' => 'User', 'email' => 'worker@example.org', 'nik' => 'N1'] + $data)->assertSessionHasErrors('password');
    $this->assertDatabaseMissing('users', ['email' => 'worker@example.org']);
    $this->post($url, ['role' => 'User', 'email' => 'worker@example.org', 'nik' => 'N1'] + $credentials + $data)->assertSessionHasNoErrors();
    expect(Hash::check($credentials['password'], User::whereEmail('worker@example.org')->firstOrFail()->password))->toBeTrue();
});

it('applies a company matrix to named roles and protects existing approval work', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $user = staffMember(1, ['submit']);
    staffMember(2, ['submit'], $user);
    $approver = staffMember(1, ['approve']);
    $company = fixtureKey('companies');
    $url = "/companies/$company/staff";
    $version = hash('sha256', json_encode(CompanyPolicy::ROLES));
    $grants = ['User' => ['maintain'], 'Approver' => ['approve']];
    $this->actingAs($admin)->get($url)->assertSee('Menu access by role')->assertDontSee('Custom');
    $this->put("$url/roles", compact('grants', 'version'))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('memberships', ['company_id' => $company, 'user_id' => $user->id, 'role' => 'User', 'permissions' => '["maintain"]']);
    $this->assertDatabaseHas('memberships', ['company_id' => fixtureKey('companies', 2), 'user_id' => $user->id, 'permissions' => '["submit"]']);
    $this->put("$url/roles", compact('grants', 'version'))->assertSessionHasErrors('grants');
    $this->put("$url/roles", ['version' => $version, 'grants' => ['User' => ['admin']]])->assertSessionHasErrors('grants.User.0');
    assignedTicket($user, $approver);
    $version = hash('sha256', DB::table('companies')->where('id', $company)->value('role_matrix'));
    $this->put("$url/roles", compact('version'))->assertSessionHasErrors('grants');
    $this->actingAs($user)->get('/employees')->assertOk();
    $this->get("/companies/$company/rules")->assertForbidden();
    $this->put("$url/roles", compact('version'))->assertForbidden();
});
