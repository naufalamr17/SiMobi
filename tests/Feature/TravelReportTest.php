<?php

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

test('financial summary uses latest budget and export includes every filtered record', function (): void {
    $owner = staffMember(1, ['submit']);
    $actor = staffMember(1, ['reports', 'maintain', 'export']);
    DB::table('memberships')->where('user_id', $actor->id)->update(['branches' => '["*"]']);
    foreach (range(1, 60) as $i) {
        assignedTicket($owner, $actor);
    }
    $this->actingAs($actor)->get('/companies/'.fixtureKey('companies', 2).'/reports')->assertForbidden();
    foreach ([50000, 90000] as $amount) {
        $this->post('/companies/'.fixtureKey('companies', 1).'/reports', ['period' => '2027-01', 'category' => 'PerDin', 'amount' => $amount, 'count' => 60, 'reason' => 'Plan'])->assertRedirect();
    }
    $this->get('/companies/'.fixtureKey('companies', 1).'/reports?period=2027-01')->assertOk()->assertSee('90,000');
    $this->assertDatabaseCount('budgets', 2);
    $response = $this->get('/records/export?type=Rail&company='.fixtureKey('companies', 1).'&page=2')->assertDownload('Travel.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'test');
    try {
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        expect($sheet->getHighestDataRow())->toBe(61);
        expect($sheet->getCell('A61')->getValue())->toBe('MLP');
    } finally {
        unlink($path);
    }
});

test('combined reporting requires separate grants and separates scheduled volume from actual travel dates', function (): void {
    $owner = staffMember(1, ['submit']);
    staffMember(2, ['submit'], $owner);
    $actor = staffMember(1, ['reports', 'combined', 'export']);
    staffMember(2, ['reports', 'export'], $actor);
    $one = assignedTicket($owner, $actor);
    $two = assignedTicket($owner, $actor, 2);
    DB::table('documents')->where('id', $one)->update(['departure' => '2026-12-31', 'status' => 'complete', 'ticket' => 'file', 'actual_price' => 456700, 'actual' => json_encode(['depart' => '2027-01-01 00:30'])]);
    DB::table('documents')->where('id', $two)->update(['type' => 'Flight', 'status' => 'complete', 'ticket' => 'file', 'actual_price' => 200000]);
    $url = '/companies/'.fixtureKey('companies', 1).'/reports';
    $filter = '?period=2027-01&combined=1';
    $this->actingAs($actor)->get($url.$filter)->assertForbidden();
    $this->get($url.'/export'.$filter)->assertForbidden();
    DB::table('memberships')->where('user_id', $actor->id)->where('company_id', fixtureKey('companies', 2))->update(['permissions' => '["reports","combined"]']);
    $response = $this->get($url.$filter)->assertOk()->assertSee('656,700')->assertSee('2027-12')->assertSee('2027-01');
    $sections = $response->viewData('sections');
    expect($sections[fixtureKey('companies', 1)]['totals']['2027-01 PerDin']['rail'])->toBe(0)
        ->and($sections[fixtureKey('companies', 1)]['totals']['2027-01 PerDin']['actual'])->toBe(456700)
        ->and($sections[fixtureKey('companies', 2)]['totals']['2027-01 PerDin']['flight_issued'])->toBe(1);
    $this->get($url.'/export'.$filter)->assertForbidden();
    DB::table('memberships')->where('user_id', $actor->id)->where('company_id', fixtureKey('companies', 2))->update(['permissions' => '["reports","combined","export"]']);
    $this->get($url.'/export'.$filter)->assertDownload('Finance-2027-01.xlsx');
    $this->get($url.'?period=2027-01')->assertOk()->assertDontSee('656,700')->assertSee('456,700');
    $previous = $this->get($url.'?period=2026-12')->assertOk()->viewData('sections')->first();
    expect($previous['totals']['2026-12 PerDin']['rail_issued'])->toBe(1)->and($previous['totals']['2026-12 PerDin']['actual'])->toBe(0);
});
