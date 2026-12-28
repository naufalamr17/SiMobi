<?php

use App\Services\ReportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    $this->owner = staffMember(1, ['submit', 'admin', 'activate']);
    $this->admin = staffMember(1, ['admin']);
    $this->reviewer = staffMember(1, ['approve']);
    $this->senior = staffMember(1, ['approve']);
    $rules = sampleRules($this->reviewer->id);
    $rules['routes']['High'] = [$this->senior->id];
    $this->actingAs($this->owner)->post('/companies/'.fixtureKey('companies', 1).'/rules', $rules)->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    $this->post('/trips', ['company' => fixtureKey('companies', 1)])->assertRedirect();
    $legs = [];
    foreach (['Flight', 'Rail'] as $type) {
        $leg = (string) Str::uuid();
        $proof = $this->postJson('/trips/'.fixtureKey('trips', 1).'/proof', ['leg' => $leg, 'file' => UploadedFile::fake()->create('proof.pdf', 25, 'application/pdf')])->assertOk()->json('proof');
        $legs[] = ['id' => $leg, 'type' => $type, 'origin' => 'Jakarta', 'destination' => 'Surabaya', 'quote' => 500000, 'proof' => $proof, 'service' => 'Direct', 'gender' => 'Male', 'carrier' => 'Carrier', 'depart' => '2027-01-01T09:00', 'arrive' => '2027-01-01T10:00', 'zone' => 'Asia/Jakarta', 'arrival_zone' => 'Asia/Jakarta'];
    }
    $people = [['id' => (string) Str::uuid(), 'type' => 'Employee', 'nik' => '001', 'legs' => $legs, 'pocket' => true, 'none' => false]];
    $payload = compact('people') + ['start' => '2027-01-01', 'end' => '2027-01-03', 'reason' => 'PerDin', 'purpose' => 'Visit', 'destination' => 'Surabaya'];
    $this->putJson('/trips/'.fixtureKey('trips', 1), compact('payload') + ['revision' => 0])->assertOk();
    $confirmation = $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', ['revision' => 1])->assertOk()->json('confirmation');
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/submit', compact('confirmation') + ['revision' => 1])->assertJsonPath('receipt', fixtureKey('trips'));
    $people[0]['legs'][0]['quote'] = '1000000';
    $this->proposal = ['record_type' => 'trip', 'record_id' => fixtureKey('trips', 1), 'reason' => 'Fare increased', 'revision' => 1, 'proposed' => compact('people')];
});

test('a threshold change reroutes only the affected leg and preserves signed forms', function (): void {
    $this->actingAs($this->reviewer);
    foreach ([1, 2, 3] as $document) {
        $document = fixtureKey('documents', $document);
        $this->post("/tasks/$document", ['revision' => 1, 'decision' => 'approve'])->assertRedirect();
    }
    $this->actingAs($this->owner)->postJson('/api/v2/change-requests', $this->proposal)->assertCreated();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 3), 'amount' => 500000, 'status' => 'awaiting_ticket']);
    $this->postJson('/api/v2/change-requests/'.fixtureKey('change_requests', 1).'/decisions', ['decision' => 'approve'])->assertForbidden();
    $this->actingAs($this->admin)->postJson('/api/v2/change-requests/'.fixtureKey('change_requests', 1).'/decisions', ['decision' => 'reject'])->assertUnprocessable();
    $this->postJson('/api/v2/change-requests/'.fixtureKey('change_requests', 1).'/decisions', ['decision' => 'approve'])->assertCreated();
    $this->assertDatabaseHas('change_requests', ['id' => fixtureKey('change_requests', 1), 'status' => 'approved']);
    $this->assertDatabaseHas('trips', ['revision' => 2, 'planned' => 1650000]);
    foreach ([1, 2] as $document) {
        $document = fixtureKey('documents', $document);
        $this->assertDatabaseHas('documents', ['id' => $document, 'revision' => 2, 'status' => 'approved']);
    }
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 3), 'revision' => 3, 'amount' => 1000000, 'status' => 'pending', 'assignee' => $this->senior->id]);
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 4), 'revision' => 1, 'status' => 'pending', 'assignee' => $this->reviewer->id]);
    $this->assertDatabaseCount('decisions', 3);
    $this->actingAs($this->reviewer)->post('/tasks/'.fixtureKey('documents', 3), ['revision' => 3, 'decision' => 'approve'])->assertForbidden();
    $this->actingAs($this->senior)->post('/tasks/'.fixtureKey('documents', 3), ['revision' => 3, 'decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 3), 'status' => 'awaiting_ticket']);
});

test('changing a quote cannot substitute another employee or smuggle protected fields', function (): void {
    foreach (['nik' => '002', 'type' => 'Guest', 'grade' => 'B', 'branch' => 'HO', 'assignee' => 1] as $key => $value) {
        $proposal = $this->proposal;
        $proposal['proposed']['people'][0][$key] = $value;
        $this->postJson('/api/v2/change-requests', $proposal)->assertUnprocessable();
    }
    $this->assertDatabaseCount('change_requests', 0);
});

test('unchanged browser form values do not open a review', function (): void {
    $input = $this->proposal;
    $person = &$input['proposed']['people'][0];
    $person['pocket'] = '1';
    $person['none'] = '0';
    $person['legs'][0]['quote'] = '500000';
    $this->post('/changes', $input)->assertSessionHasErrors('proposed');
    $this->assertDatabaseCount('change_requests', 0);
});

test('an issued ticket stays available while the replacement goes through approval and issuance', function (): void {
    $operations = staffMember(1, ['issue']);
    $reporter = staffMember(1, ['reports']);
    $flights = fn (): int => app(ReportService::class)->summary($reporter, fixtureKey('companies'), ['period' => '2027-01'])['totals']['2027-01 PerDin']['flight'];
    $this->actingAs($this->reviewer)->post('/tasks/'.fixtureKey('documents', 3), ['revision' => 1, 'decision' => 'approve'])->assertRedirect();
    $this->actingAs($operations)->post('/tasks/'.fixtureKey('documents', 3), ['revision' => 2, 'decision' => 'issue', 'ticket' => UploadedFile::fake()->create('original.pdf', 24, 'application/pdf')])->assertRedirect();
    $this->actingAs($this->owner)->post('/changes', $this->proposal)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('change_requests', ['id' => fixtureKey('change_requests', 1), 'status' => 'fulfillment']);
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 3), 'amount' => 500000, 'status' => 'issued']);
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 5), 'parent_id' => fixtureKey('documents', 3), 'amount' => 1000000, 'status' => 'pending', 'assignee' => $this->senior->id]);
    expect($flights())->toBe(1);
    $this->actingAs($this->owner)->get('/tasks/'.fixtureKey('documents', 3))->assertOk()->assertDontSee('Request return');
    $this->actingAs($operations)->get('/tasks/changes')->assertOk()->assertSee('Flight · '.$this->owner->name.' · 2027-01-01')->assertDontSee('Flight #'.fixtureKey('documents', 5));
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'fulfill', 'reason' => 'Premature'])->assertSessionHasErrors('decision');
    $this->actingAs($this->senior)->post('/tasks/'.fixtureKey('documents', 5), ['revision' => 1, 'decision' => 'approve'])->assertRedirect();
    $this->actingAs($operations)->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'fulfill', 'reason' => 'Still missing ticket'])->assertSessionHasErrors('decision');
    $this->post('/tasks/'.fixtureKey('documents', 5), ['revision' => 2, 'decision' => 'issue', 'ticket' => UploadedFile::fake()->create('replacement.pdf', 30, 'application/pdf')])->assertRedirect();
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'fulfill', 'reason' => 'Replacement issued'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('change_requests', ['id' => fixtureKey('change_requests', 1), 'status' => 'fulfilled']);
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 3), 'status' => 'replaced', 'amount' => 500000]);
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 5), 'status' => 'issued', 'amount' => 1000000]);
    expect($flights())->toBe(1);
    $this->actingAs($this->owner)->get('/tasks/'.fixtureKey('documents', 3).'/file/ticket')->assertDownload();
    $this->get('/tasks/'.fixtureKey('documents', 5).'/file/ticket')->assertDownload();
    $proposal = $this->proposal;
    $proposal['revision'] = 2;
    $proposal['proposed']['people'][0]['legs'][0]['quote'] = 900000;
    $this->post('/changes', $proposal)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post('/changes/'.fixtureKey('change_requests', 2), ['decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 6), 'parent_id' => fixtureKey('documents', 5), 'amount' => 900000, 'assignee' => $this->reviewer->id]);
    $this->actingAs($this->reviewer)->post('/tasks/'.fixtureKey('documents', 6), ['decision' => 'reject', 'revision' => 1, 'remarks' => 'Denied', 'detail' => 'Not available'])->assertRedirect();
    $this->actingAs($operations)->post('/changes/'.fixtureKey('change_requests', 2), ['decision' => 'fulfill', 'reason' => 'Keep existing booking'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 5), 'status' => 'issued']);
    $this->assertDatabaseHas('change_requests', ['id' => fixtureKey('change_requests', 2), 'status' => 'needs_revision']);
    $this->assertDatabaseHas('trips', ['id' => fixtureKey('trips', 1), 'planned' => 1650000]);
    $this->actingAs($this->owner)->get('/changes')->assertOk()->assertSee('Revise and resubmit');
});

test('changing a signed payment form requires a separate approval and preserves the original snapshot', function (): void {
    $operations = staffMember(1, ['issue']);
    $this->actingAs($this->reviewer)->post('/tasks/'.fixtureKey('documents', 2), ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $proposal = $this->proposal;
    $proposal['proposed']['people'][0]['legs'][0]['quote'] = 500000;
    $proposal['proposed']['people'][0]['meals'] = 2;
    $this->actingAs($this->owner)->post('/changes', $proposal)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'approve'])->assertRedirect();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 5), 'parent_id' => fixtureKey('documents', 2), 'status' => 'pending', 'amount' => 390000]);
    $this->actingAs($operations)->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'fulfill', 'reason' => 'Approver pending'])->assertSessionHasErrors('decision');
    $this->actingAs($this->reviewer)->post('/tasks/'.fixtureKey('documents', 5), ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $this->actingAs($operations)->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'fulfill', 'reason' => 'Payment form reissued'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 2), 'amount' => 150000, 'status' => 'replaced']);
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 5), 'amount' => 390000, 'status' => 'approved']);
    $this->assertDatabaseHas('trips', ['id' => fixtureKey('trips', 1), 'planned' => 1390000]);
});

test('declined allowance corrections preserve the original amount and allow resubmission', function (): void {
    $operations = staffMember(1, ['issue']);
    $this->actingAs($this->reviewer)->post('/tasks/'.fixtureKey('documents', 2), ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    $proposal = $this->proposal;
    $proposal['proposed']['people'][0]['legs'][0]['quote'] = 500000;
    $proposal['proposed']['people'][0]['meals'] = 2;
    $this->actingAs($this->owner)->post('/changes', $proposal)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'approve'])->assertRedirect();
    $this->actingAs($this->reviewer)->post('/tasks/'.fixtureKey('documents', 5), ['decision' => 'reject', 'revision' => 1, 'remarks' => 'Check meals', 'detail' => 'Need itinerary'])->assertRedirect();
    $this->actingAs($operations)->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'fulfill', 'reason' => 'Keep original form'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('documents', ['id' => fixtureKey('documents', 2), 'status' => 'approved', 'amount' => 150000]);
    $this->assertDatabaseHas('trips', ['id' => fixtureKey('trips', 1), 'planned' => 1150000, 'revision' => 3]);
    $proposal['previous'] = fixtureKey('change_requests');
    $proposal['revision'] = 3;
    $this->actingAs($this->owner)->post('/changes', $proposal)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('change_requests', ['id' => fixtureKey('change_requests', 2), 'previous' => fixtureKey('change_requests', 1), 'status' => 'pending']);
});

test('a correction keeps private evidence across validation and only assigned reviewers may read it', function (): void {
    $leg = $this->proposal['proposed']['people'][0]['legs'][0];
    $upload = fn (string $id): array => ['leg' => $id, 'file' => UploadedFile::fake()->create('revised.pdf', 20, 'application/pdf')];
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/evidence', $upload((string) Str::uuid()))->assertUnprocessable();
    $proof = $this->postJson('/trips/'.fixtureKey('trips', 1).'/evidence', $upload($leg['id']))->assertOk()->json('proof');
    $this->get('/trips/'.fixtureKey('trips', 1))->assertOk()->assertSee('Replace file');
    $draft = ['record_type' => 'trip', 'record_id' => fixtureKey('trips', 1), 'revision' => 1];
    $fields = ['proposed[people][0][legs][0][proof]' => (string) $proof, 'reason' => 'Updated offer'];
    $version = $this->postJson('/changes/draft', $draft + compact('fields'))->assertOk()->json('version');
    $this->postJson('/changes/draft', $draft + compact('fields'))->assertConflict();
    $this->postJson('/changes/draft', $draft)->assertJsonPath('fields.reason', 'Updated offer')->assertJsonPath('version', $version);
    $this->actingAs($this->reviewer)->postJson('/changes/draft', $draft)->assertForbidden();
    $this->postJson('/trips/'.fixtureKey('trips', 1).'/evidence', $upload($leg['id']))->assertForbidden();
    $proposal = $this->proposal;
    $proposal['proposed']['people'][0]['legs'][0]['proof'] = $proof;
    $this->actingAs($this->owner)->post('/changes', $proposal)->assertSessionHasNoErrors();
    $this->postJson('/changes/draft', $draft)->assertJsonPath('version', null);
    $url = '/changes/'.fixtureKey('change_requests', 1)."/evidence/$proof";
    $this->get($url)->assertDownload();
    $this->actingAs($this->reviewer)->get($url)->assertNotFound();
    $this->actingAs(staffMember(2, ['admin']))->get($url)->assertNotFound();
    $this->actingAs($this->admin)->get('/tasks/changes')->assertOk()->assertSee('Download evidence');
    $this->get($url)->assertDownload();
    $this->get('/changes/'.fixtureKey('change_requests', 1).'/evidence/'.$leg['proof'])->assertNotFound();
    $this->post('/changes/'.fixtureKey('change_requests', 1), ['decision' => 'reject', 'reason' => 'Check dates'])->assertRedirect();
    $this->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get($url)->assertDownload();
});
