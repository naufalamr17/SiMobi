<?php

use Illuminate\Support\Facades\Storage;

test('legacy source collisions remain separate and conflicting replay rolls back', function (): void {
    $disk = Storage::fake('local');
    $row = ['table' => 'ticket_requests', 'row' => ['id' => 42, 'number' => '001', 'attachment' => 'same.pdf', 'actual_price' => '1000.25']];
    $disk->put('sample.jsonl', json_encode($row));
    $path = $disk->path('sample.jsonl');
    foreach (['TravelManagementSystem', 'TravelMngSys'] as $source) {
        foreach ([1, 2] as $attempt) {
            $this->artisan('simobi:stage', compact('source', 'path'))->assertSuccessful();
        }
    }
    $this->assertDatabaseCount('legacy_records', 2);
    $this->assertDatabaseHas('legacy_records', ['company_id' => fixtureKey('companies', 2), 'source_key' => '42', 'issue' => 'Operations file verification']);
    $row['row']['actual_price'] = '1200.25';
    $disk->put('sample.jsonl', json_encode(['table' => 'employees', 'row' => ['id' => 1]])."\n".json_encode($row));
    $this->artisan('simobi:stage', compact('source', 'path'))->assertFailed();
    $this->assertDatabaseCount('legacy_records', 2);
    $this->assertDatabaseCount('travel_notices', 0);
});
