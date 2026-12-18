<?php

use App\Policies\CompanyPolicy;
use Illuminate\Support\Facades\DB;

it('links the selected company and reporting month even when no costs are available', function (): void {
    $user = staffMember(1, ['reports']);
    staffMember(2, ['reports'], $user);
    $company = fixtureKey('companies', 2);

    $response = $this->actingAs($user)->get('/dashboard?company='.$company.'&period=2028-05');

    $response->assertOk()
        ->assertSeeText('No flight costs for EMAS in 2028.')
        ->assertSee(route('reports.index', [$company, 'period' => '2028-05']))
        ->assertDontSee(route('reports.index', [fixtureKey('companies', 1), 'period' => '2028-05']));
});

it('keeps the approval shortcut and hides report controls for approvers', function (): void {
    $approver = staffMember(1, ['approve']);

    $response = $this->actingAs($approver)->get('/dashboard');

    $response->assertOk()
        ->assertSee(route('tasks.index', ['status' => 'pending']))
        ->assertSeeText('My work')
        ->assertDontSeeText('View report')
        ->assertDontSeeText('Flight costs by month');
});

it('uses only authorized SiMobi figures even with a legacy query parameter', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $owner = staffMember(1, ['submit']);
    $id = assignedTicket($owner, $admin);
    DB::table('documents')->where('id', $id)->update(['type' => 'Flight', 'actual_price' => 457000, 'status' => 'complete']);
    $url = '/dashboard?company='.fixtureKey('companies', 1).'&period=2027-01';
    $this->actingAs($owner)->get($url)->assertForbidden();
    $this->actingAs($admin)->get($url.'&source=legacy')->assertOk()->assertSee('457,000')->assertDontSee('Legacy TMS');
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $this->get($url)->assertOk()->assertSee('457,000')->assertSee('Flight costs by month');
    $this->get('/dashboard?company='.fixtureKey('companies', 2))->assertForbidden();
    $this->get($url.'&source=legacy')->assertOk()->assertSee('457,000')->assertDontSee('name="source"', false);
});

test('dashboard counts assigned work across MLP and EMAS and excludes unassigned staff', function (): void {
    $owner = staffMember(1, ['submit']);
    staffMember(2, ['submit'], $owner);
    $actor = staffMember(1, ['approve']);
    staffMember(2, ['approve'], $actor);
    assignedTicket($owner, $actor);
    assignedTicket($owner, $actor, 2);
    $this->actingAs($actor)->get('/dashboard')->assertOk()->assertSee('Passenger')->assertSee('EMAS')->assertViewHas('tasks', fn ($rows) => $rows->total() === 2);
    $this->actingAs(staffMember(2, ['approve']))->get('/dashboard')->assertDontSee('Passenger')->assertSee('no open assignments');
});
