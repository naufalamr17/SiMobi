<?php

use App\Policies\CompanyPolicy;
use App\Repositories\Notices;
use App\Services\NoticeService;
use Illuminate\Support\Facades\DB;

test('daily digest deduplicates pending flights today through day seven and excludes later flights', function (): void {
    $this->travelTo(now('Asia/Jakarta')->setTime(12, 0));
    $owner = staffMember(1, ['submit', 'admin', 'activate']);
    $actor = staffMember(1, ['approve']);
    $this->actingAs($owner)->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($actor->id))->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    foreach ([0, 7, 8] as $day) {
        $id = assignedTicket($owner, $actor);
        DB::table('documents')->where('id', $id)->update(['type' => 'Flight', 'departure' => now('Asia/Jakarta')->addDays($day)->toDateString()]);
    }
    $company = DB::table('companies')->find(fixtureKey('companies', 1));
    expect(app(Notices::class)->flights($company)->pluck('id')->all())->toBe([fixtureKey('documents'), fixtureKey('documents', 2)]);
    $service = app(NoticeService::class);
    $service->digest();
    $service->digest();
    $this->assertDatabaseCount('travel_notices', 1);
    $service->deliver();
    $this->assertDatabaseHas('travel_notices', ['state' => 'sent', 'attempts' => 1]);
});

it('notifies only the creator and configured administrator on final approval', function (string $decision): void {
    $owner = staffMember(1, ['submit']);
    $reviewer = staffMember(1, ['approve']);
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $operator = staffMember(1, ['issue']);
    config(['mail.admin_address' => $admin->email]);
    $ticket = assignedTicket($owner, $reviewer);
    DB::table('documents')->where('id', $ticket)->update(['type' => 'Flight']);
    $this->actingAs($decision === 'approve' ? $reviewer : $admin)->post("/tasks/$ticket", ['decision' => $decision, 'revision' => 1, 'remarks' => 'Confirmed'])->assertRedirect();
    $this->assertDatabaseCount('travel_notices', 2);
    $this->assertDatabaseHas('travel_notices', ['user_id' => $admin->id, 'event' => 'Flight approval complete']);
    $this->assertDatabaseHas('travel_notices', ['user_id' => $owner->id, 'event' => 'Flight approval complete']);
    $this->actingAs($operator)->get('/tasks')->assertSee('Passenger');
    $this->get('/notifications')->assertDontSee('Flight approval complete');
    $this->post('/notifications/'.fixtureKey('travel_notices'))->assertNotFound();
    $this->actingAs($owner)->get('/notifications')->assertSee('Unread')->assertSee('Flight approval complete');
    $notice = DB::table('travel_notices')->where('user_id', $owner->id)->value('id');
    $this->post("/notifications/$notice")->assertRedirect('/trips/'.fixtureKey('trips'));
    $this->get('/notifications')->assertSee('Read')->assertSee('0 unread');
    $this->actingAs($admin)->get('/notifications')->assertSee('1 unread');
    app(NoticeService::class)->deliver();
    expect(DB::table('travel_notices')->where('state', 'sent')->count())->toBe(2);
})->with(['approve', 'approve_final']);

it('deduplicates the admin email when the creator has the same address', function (): void {
    $owner = staffMember(1, ['submit']);
    $reviewer = staffMember(1, ['approve']);
    config(['mail.admin_address' => $owner->email]);
    $id = assignedTicket($owner, $reviewer);
    $this->actingAs($reviewer)->post("/tasks/$id", ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $this->assertDatabaseCount('travel_notices', 1);
});
