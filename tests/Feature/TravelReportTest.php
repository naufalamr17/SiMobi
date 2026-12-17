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
    $this->actingAs($actor)->get('/companies/2/reports')->assertForbidden();
    foreach ([50000, 90000] as $amount) {
        $this->post('/companies/1/reports', ['period' => '2027-01', 'category' => 'PerDin', 'amount' => $amount, 'count' => 60, 'reason' => 'Plan'])->assertRedirect();
    }
    $this->get('/companies/1/reports?period=2027-01')->assertOk()->assertSee('90,000');
    $this->assertDatabaseCount('budgets', 2);
    $response = $this->get('/records/export?type=Rail&company=1&page=2')->assertDownload('Travel.xlsx');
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
