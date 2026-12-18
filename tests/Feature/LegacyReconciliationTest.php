<?php

use App\Services\LegacyIntake;
use App\Services\LegacyReconciliation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->disk = Storage::fake('local');
    $this->admin = staffMember(1, ['admin', 'maintain', 'submit']);
    staffMember(2, ['admin', 'maintain', 'submit'], $this->admin);
    DB::table('memberships')->update(['branches' => '["*"]']);
    $this->manifest = ['company' => 'MLP', 'reviewer' => $this->admin->id, 'reason' => 'Synthetic reconciliation', 'records' => [
        'ticket_requests:42' => ['owner' => $this->admin->id, 'employee' => fixtureKey('employees'), 'status' => 'complete', 'group' => 'A'],
    ], 'totals' => ['2027-01 Flight' => ['rows' => 1, 'planned' => 125000, 'actual' => 100000, 'open' => 0, 'files' => 1]]];
    $this->row = ['id' => 42, 'nik' => '001', 'form' => '001', 'jenis' => 'PerDin', 'flight_date' => '2027-01-22', 'price' => '125000.00', 'actual_price' => 100000, 'e_ticket' => 'same.pdf'];
});

test('rehearsal rolls back and replay keeps company-specific records and files without notices', function (): void {
    foreach (LegacyIntake::SOURCES as $source => $code) {
        $row = $this->row + ['e_ticket_sha256' => hash('sha256', $code)];
        $this->disk->put("legacy-input/$source/same.pdf", $code);
        $this->disk->put('stage.jsonl', json_encode(['table' => 'ticket_requests', 'row' => $row]));
        app(LegacyIntake::class)->stage($source, $this->disk->path('stage.jsonl'));
        $manifest = $this->manifest;
        $manifest['company'] = $code;
        $manifest['records']['ticket_requests:42']['employee'] = fixtureKey('employees', $code === 'MLP' ? 1 : 2);
        $this->disk->put('manifest.json', json_encode($manifest));
        $input = ['source' => $source, 'manifest' => $this->disk->path('manifest.json')];
        $this->artisan('simobi:reconcile', $input)->expectsOutputToContain('rolled back')->assertSuccessful();
        $this->assertDatabaseCount('documents', $code === 'MLP' ? 0 : 1);
        $this->artisan('simobi:reconcile', $input + ['--apply' => true])->expectsOutputToContain('"added":1')->assertSuccessful();
        $this->artisan('simobi:reconcile', $input + ['--apply' => true])->expectsOutputToContain('"replayed":1')->assertSuccessful();
        $ticket = DB::table('documents')->latest('id')->first();
        expect($this->disk->get($ticket->ticket))->toBe($code);
        $this->actingAs($this->admin)->get('/tasks/'.$ticket->id.'/file/ticket')->assertDownload();
    }
    $this->assertDatabaseCount('documents', 2);
    $this->assertDatabaseCount('trips', 2);
    $this->assertDatabaseCount('travel_notices', 0);
    expect(DB::table('legacy_records')->distinct()->count('target_id'))->toBe(2);
});

test('unresolved identity, missing evidence, open stage or differing totals block an entire batch', function (): void {
    $source = 'TravelManagementSystem';
    $this->disk->put('stage.jsonl', json_encode(['table' => 'ticket_requests', 'row' => $this->row + ['file_hash' => hash('sha256', 'test')]]));
    app(LegacyIntake::class)->stage($source, $this->disk->path('stage.jsonl'));
    $service = app(LegacyReconciliation::class);
    $manifest = $this->manifest;
    $map = &$manifest['records']['ticket_requests:42'];
    $map['employee'] = fixtureKey('employees', 2);
    expect(fn () => $service->run($source, $manifest, true))->toThrow(DomainException::class, 'HR must');
    $map['employee'] = fixtureKey('employees', 1);
    $map['status'] = 'pending';
    expect(fn () => $service->run($source, $manifest, true))->toThrow(DomainException::class, 'open approval');
    $map['status'] = 'complete';
    expect(fn () => $service->run($source, $manifest, true))->toThrow(DomainException::class, 'file missing');
    $this->disk->put("legacy-input/$source/same.pdf", 'test');
    $manifest['totals']['2027-01 Flight']['actual'] = 0;
    expect(fn () => $service->run($source, $manifest, true))->toThrow(DomainException::class, 'source totals');
    $this->assertDatabaseCount('documents', 0);
    $this->assertDatabaseCount('trips', 0);
    expect($this->disk->allFiles('companies'))->toBeEmpty();
});

test('related records keep their original references and a verified live assignment', function (): void {
    $source = 'TravelManagementSystem';
    $reviewer = staffMember(1, ['approve']);
    $rows = [
        ['table' => 'surat_tugas', 'row' => ['id' => 1, 'nik' => '001', 'no' => 'STPD-A', 'start_date' => '2027-01-22', 'end_date' => '2027-01-23']],
        ['table' => 'train_requests', 'row' => ['id' => 2, 'nik' => '001', 'train_date' => '2027-01-22', 'price' => 12345, 'form' => 'STPD-A', 'open_task' => true]],
        ['table' => 'rabs', 'row' => ['id' => 3, 'month' => '2027-01', 'type' => 'PerDin', 'total' => 2, 'planned_amount' => 125000]],
    ];
    $this->disk->put('stage.jsonl', collect($rows)->map(fn (array $row): string => json_encode($row))->implode("\n"));
    app(LegacyIntake::class)->stage($source, $this->disk->path('stage.jsonl'));
    $manifest = $this->manifest;
    $common = ['owner' => $this->admin->id, 'employee' => fixtureKey('employees'), 'group' => 'A'];
    $manifest['records'] = ['surat_tugas:1' => $common + ['status' => 'approved'], 'train_requests:2' => $common + ['status' => 'pending', 'route' => [$reviewer->id]], 'rabs:3' => ['owner' => $this->admin->id]];
    $service = app(LegacyReconciliation::class);
    $manifest['totals'] = $service->run($source, array_diff_key($manifest, ['totals' => true]), false)['totals'];
    $service->run($source, $manifest, true);
    $this->assertDatabaseCount('trips', 1);
    $this->assertDatabaseCount('budgets', 1);
    $this->assertDatabaseHas('documents', ['type' => 'Rail', 'assignee' => $reviewer->id]);
    $this->actingAs($this->admin)->get('/trips/'.fixtureKey('trips', 1))->assertOk()->assertSee('STPD-A');
    $this->actingAs($reviewer)->get('/tasks/'.fixtureKey('documents', 2))->assertOk()->assertSee('train_requests:2');
    $this->assertDatabaseCount('decisions', 0);
});

test('onboarding aliases reference the reviewed flight without creating a duplicate passenger or login', function (): void {
    $source = 'TravelManagementSystem';
    $row = $this->row;
    unset($row['actual_price'],$row['e_ticket'],$row['nik']);
    $rows = [['table' => 'ticket_requests', 'row' => $row], ['table' => 'onboarding_user', 'row' => ['id' => 9, 'id_ticket' => 42, 'nama' => 'Synthetic']]];
    $this->disk->put('stage.jsonl', collect($rows)->map(fn (array $entry): string => json_encode($entry))->implode("\n"));
    app(LegacyIntake::class)->stage($source, $this->disk->path('stage.jsonl'));
    $manifest = $this->manifest;
    $manifest['records'] = ['ticket_requests:42' => ['owner' => fixtureKey('users'), 'name' => 'Synthetic', 'branch' => 'HO', 'traveler' => 'Onboarding', 'reason' => 'Onboarding', 'status' => 'rejected'], 'onboarding_user:9' => ['document' => 'ticket_requests:42']];
    $manifest['totals']['2027-01 Flight']['actual'] = 0;
    $manifest['totals']['2027-01 Flight']['files'] = 0;
    $service = app(LegacyReconciliation::class);
    $service->run($source, $manifest, true);
    expect($service->run($source, $manifest, true)['replayed'])->toBe(2);
    $this->assertDatabaseCount('documents', 1);
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseHas('legacy_records', ['source_table' => 'onboarding_user', 'target_id' => fixtureKey('documents')]);
});
