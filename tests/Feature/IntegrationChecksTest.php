<?php

use App\Services\Itinerary;
use App\Services\NoticeService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('Microsoft callback binds only an active account in the configured tenant with one time state', function (string $scenario): void {
    $tenant = (string) Str::uuid();
    $object = (string) Str::uuid();
    $employee = staffMember(1, ['submit']);
    $employee->forceFill(['microsoft_identity' => ($scenario === 'unlinked' ? Str::uuid() : $tenant).'/'.$object, 'active' => $scenario !== 'inactive'])->save();
    config(['services.microsoft' => ['tenant' => $tenant, 'client_id' => 'synthetic', 'secret' => 'synthetic']]);
    Http::preventStrayRequests();
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['access_token' => 'synthetic-graph-token']),
        'graph.microsoft.com/*' => Http::response(['id' => $object]),
    ]);
    $redirect = $this->get('/microsoft')->assertRedirect();
    parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $params);
    expect($params['code_challenge_method'])->toBe('S256');
    $state = $scenario === 'invalid-state' ? 'different' : $params['state'];
    $url = '/microsoft?'.http_build_query(['code' => 'masked', 'state' => $state]);
    if ($scenario === 'linked') {
        $this->get($url)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($employee);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/token') && rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === $params['code_challenge']);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer synthetic-graph-token'));
    } else {
        $this->get($url)->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->assertGuest();
        Http::assertSentCount($scenario === 'invalid-state' ? 0 : 2);
    }
    $this->assertDatabaseCount('users', 1);
})->with(['linked', 'unlinked', 'inactive', 'invalid-state']);

test('a failed approval email retries once without duplicating work and skips revoked reviewers', function (): void {
    $owner = staffMember(1, ['submit']);
    $reviewer = staffMember(1, ['approve']);
    $ticket = assignedTicket($owner, $reviewer);
    $service = app(NoticeService::class);
    $service->document(fixtureKey('companies'), $ticket);
    $service->document(fixtureKey('companies'), $ticket);
    $this->assertDatabaseCount('travel_notices', 1);
    Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('Synthetic transport failure'));
    $service->deliver();
    $this->assertDatabaseHas('travel_notices', ['attempts' => 1, 'state' => 'retry']);
    $service->deliver();
    $this->travel(3)->minutes();
    Mail::shouldReceive('raw')->once()->withArgs(fn (string $text, Closure $configure): bool => str_contains($text, route('tasks.show', $ticket)) && ! str_contains($text, 'Passenger'));
    $service->deliver();
    $service->deliver();
    $this->assertDatabaseHas('travel_notices', ['attempts' => 2, 'state' => 'sent']);
    $second = assignedTicket($owner, $reviewer);
    $service->document(fixtureKey('companies'), $second);
    DB::table('memberships')->where('user_id', $reviewer->id)->update(['active' => false]);
    $service->deliver();
    $this->assertDatabaseHas('travel_notices', ['state' => 'skipped']);
    $this->assertDatabaseCount('decisions', 0);
    $this->assertDatabaseCount('documents', 2);
});

test('each travel reason submits once per company with separate authorized tasks', function (int $company): void {
    Storage::fake('local');
    $owner = staffMember($company, ['submit', 'admin', 'activate']);
    $reviewer = staffMember($company, ['approve', 'reports']);
    $settings = sampleRules($reviewer->id);
    $settings['prefix'] = $company === 1 ? 'MLP' : 'EMAS';
    $company = fixtureKey('companies', $company);
    $this->actingAs($owner)->post("/companies/$company/rules", $settings)->assertSessionHasNoErrors();
    $this->post("/companies/$company/status")->assertSessionHasNoErrors();
    foreach (Itinerary::REASONS as $index => $reason) {

        $this->post('/trips', ['company' => $company])->assertRedirect();
        $id = fixtureKey('trips', $index + 1);
        $person = (string) Str::uuid();
        $leg = (string) Str::uuid();
        $proof = $this->postJson("/trips/$id/proof", ['leg' => $leg, 'file' => UploadedFile::fake()->create('price.pdf', 15, 'application/pdf')])->assertOk()->json('proof');
        $flight = ['id' => $leg, 'type' => 'Flight', 'gender' => 'Male', 'quote' => 790000, 'carrier' => 'Demo', 'origin' => 'Jakarta', 'destination' => 'Kendari', 'depart' => '2027-01-01T07:00', 'arrive' => '2027-01-01T11:00', 'zone' => 'Asia/Jakarta', 'arrival_zone' => 'Asia/Makassar', 'service' => 'Direct', 'proof' => $proof];
        $traveler = ['id' => $person, 'type' => 'Employee', 'nik' => '001', 'legs' => [$flight]];
        if ($reason === 'Onboarding') {
            $traveler = ['id' => $person, 'type' => 'Onboarding', 'sponsor' => '001', 'name' => 'New staff', 'organization' => 'Demo', 'phone' => '08111111111', 'grade' => 'A', 'legs' => [$flight]];
        } elseif ($reason === 'Cuti Roster') {
            $traveler['leave'] = 'Plane';
            $traveler['proof'] = $this->postJson("/trips/$id/proof", ['leg' => $person, 'file' => UploadedFile::fake()->create('leave.pdf', 15, 'application/pdf')])->assertOk()->json('proof');
        } elseif ($reason === 'PerDin') {
            $traveler += ['lodging' => 'Hotel', 'hotel' => 'Sample', 'hotel_price' => 400000, 'checkin' => '2027-01-01', 'checkout' => '2027-01-02'];
        }
        $payload = compact('reason') + ['purpose' => 'Synthetic trip', 'destination' => 'Kendari', 'start' => '2027-01-01', 'end' => '2027-01-02', 'people' => [$traveler]];
        $this->putJson("/trips/$id", compact('payload') + ['revision' => 0])->assertOk();
        $confirmation = $this->postJson("/trips/$id/submit", ['revision' => 1])->assertOk()->json('confirmation');
        foreach ([1, 2] as $try) {
            $this->postJson("/trips/$id/submit", compact('confirmation') + ['revision' => 1])->assertJsonPath('receipt', $id);
        }
        $this->assertDatabaseHas('trips', ['id' => $id, 'reason' => $reason, 'company_id' => $company]);
    }
    $this->assertDatabaseCount('documents', 9);
    $this->assertDatabaseCount('travel_notices', 8);
    $this->actingAs($reviewer)->get('/tasks?status=pending')->assertOk()->assertViewHas('rows', fn ($page): bool => $page->total() === 8);
    $hotel = $this->get('/tasks?type=Hotel')->assertOk()->viewData('rows')->first();
    $fpd = $this->get('/tasks?type=FPD')->assertOk()->viewData('rows')->first();
    expect($hotel->id)->toBe($fpd->id);
    $this->post("/tasks/$hotel->id", ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $this->get('/tasks?type=FPD')->assertViewHas('rows', fn ($page): bool => $page->total() === 0);
    $this->get('/tasks?type=STPD')->assertViewHas('rows', fn ($page): bool => $page->total() === 1);
    $this->get("/companies/$company/reports?period=2027-01")->assertOk()->assertSee('Onboarding')->assertSee('Cuti/Onsite')->assertSee('Mutasi')->assertSee('Terminate');
})->with([1, 2]);
