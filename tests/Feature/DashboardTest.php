<?php

use App\Policies\CompanyPolicy;
use Illuminate\Support\Facades\DB;

it('separates monthly company analytics from read only legacy figures', function (): void {
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $owner = staffMember(1, ['submit']);
    $id = assignedTicket($owner, $admin);
    DB::table('documents')->where('id', $id)->update(['type' => 'Flight', 'actual_price' => 457000, 'status' => 'complete']);
    $url = '/dashboard?company=1&period=2027-01';
    $this->actingAs($owner)->get($url)->assertForbidden();
    $this->actingAs($admin)->get($url.'&source=legacy')->assertForbidden();
    DB::table('memberships')->where('user_id', $admin->id)->update(['branches' => '["*"]']);
    $this->get($url)->assertOk()->assertSee('457,000')->assertSee('Flight costs by month');
    $this->get('/dashboard?company=2')->assertForbidden();
    DB::statement("ATTACH DATABASE ':memory:' AS travelmanagementsystem");
    foreach (['employees(branch_name)', 'plan_cuti_rosters(nama_karyawan,period,start_date,end_date,total)', 'ticket_requests(flight_date,jenis,nik,price,actual_price)', 'train_requests(train_date)', 'business_trips(start_date,hotel_price)', 'rabs(month,type,planned_amount,total)'] as $schema) {
        DB::statement('CREATE TABLE travelmanagementsystem.'.$schema);
    }
    DB::table('travelmanagementsystem.ticket_requests')->insert(['flight_date' => '2027-01-19', 'jenis' => 'Perjalanan Dinas', 'nik' => 'External', 'price' => 567800, 'actual_price' => 546000]);
    $this->get($url.'&source=legacy')->assertOk()->assertSee('Visitor')->assertSee('546,000')->assertDontSee('457,000');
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
