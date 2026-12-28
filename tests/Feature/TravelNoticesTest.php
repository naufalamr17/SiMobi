<?php

use App\Policies\CompanyPolicy;
use App\Repositories\Notices;
use App\Services\NoticeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('keeps demo notifications in the inbox without using SMTP', function (): void {
    config(['mail.default' => 'smtp']);
    $owner = staffMember(1, ['submit']);
    $reviewer = staffMember(1, ['approve']);
    $reviewer->update(['email' => 'reviewer@simobi.example.invalid']);
    $ticket = assignedTicket($owner, $reviewer);
    $service = app(NoticeService::class);
    $service->document(fixtureKey('companies'), $ticket);
    Mail::shouldReceive('raw')->never();
    $service->deliver();
    $this->assertDatabaseHas('travel_notices', ['user_id' => $reviewer->id, 'state' => 'in_app']);
    $this->actingAs($reviewer)->get('/notifications')->assertOk()->assertSee('Review required')->assertSee('1 unread');
});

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

it('notifies only the creator and company administrators on final approval', function (string $decision): void {
    $owner = staffMember(1, ['submit']);
    $reviewer = staffMember(1, ['approve', 'admin']);
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $operator = staffMember(1, ['issue']);
    staffMember(2, CompanyPolicy::PERMISSIONS);
    $otherBranch = staffMember(1, CompanyPolicy::PERMISSIONS);
    DB::table('memberships')->where('user_id', $otherBranch->id)->update(['branches' => '["Site"]']);
    DB::table('memberships')->where('user_id', $admin->id)->update(['role' => null]);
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
    $adminNotice = DB::table('travel_notices')->where('user_id', $admin->id)->value('id');
    $this->post("/notifications/$adminNotice")->assertRedirect("/tasks/$ticket");
    app(NoticeService::class)->deliver();
    expect(DB::table('travel_notices')->where('state', 'sent')->count())->toBe(2);
})->with(['approve', 'approve_final']);

it('sends a single update when the creator is the administrator', function (): void {
    $owner = staffMember(1, CompanyPolicy::PERMISSIONS);
    $reviewer = staffMember(1, ['approve']);
    $id = assignedTicket($owner, $reviewer);
    $this->actingAs($reviewer)->post("/tasks/$id", ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $this->assertDatabaseCount('travel_notices', 1);
});

it('skips final approval email after administrator access is revoked', function (): void {
    $owner = staffMember(1, ['submit']);
    $reviewer = staffMember(1, ['approve']);
    $admin = staffMember(1, CompanyPolicy::PERMISSIONS);
    $id = assignedTicket($owner, $reviewer);
    $this->actingAs($reviewer)->post("/tasks/$id", ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    DB::table('memberships')->where('user_id', $admin->id)->update(['role' => 'User', 'permissions' => '["submit"]']);
    app(NoticeService::class)->deliver();
    $this->assertDatabaseHas('travel_notices', ['user_id' => $admin->id, 'state' => 'skipped']);
    $this->assertDatabaseHas('travel_notices', ['user_id' => $owner->id, 'state' => 'sent']);
});
