<?php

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
