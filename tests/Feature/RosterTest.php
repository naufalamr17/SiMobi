<?php

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

test('plan preview flags invalid dates and double import preserves two periods and text NIK', function (): void {
    $staff = staffMember(1, ['maintain']);
    $book = new Spreadsheet;
    $sheet = $book->getActiveSheet();
    $sheet->fromArray([
        ['nik', 'nama_karyawan', 'divisi', 'jabatan', 'poh', 'start_date', 'end_date', 'total'],
        ['001', 'Staff', 'Test', 'Test', 'Test', '2027-01-03', '2027-01-04', 200000],
        ['001', 'Staff', 'Test', 'Test', 'Test', '2027-01-20', '2027-01-21', 200000],
        ['001', 'Staff', 'Test', 'Test', 'Test', '2027-01-32', '2027-01-31', 200000],
    ]);
    ob_start();
    (new Xlsx($book))->save('php://output');
    $file = UploadedFile::fake()->createWithContent('plan.xlsx', ob_get_clean());
    $period = '2027-01';
    $result = $this->actingAs($staff)->post('/companies/'.fixtureKey('companies', 1).'/roster/preview', compact('period', 'file'))->assertOk()->assertSee('Row 4')->assertSee('2 new rows');
    $batch = $result->viewData('batch');
    $this->assertDatabaseCount('roster_plans', 0);
    foreach ([2, 0] as $count) {
        $this->post('/companies/'.fixtureKey('companies', 1).'/roster/import', compact('period', 'batch'))->assertSessionHas('notice', "$count plans imported.");
    }
    $this->assertDatabaseCount('roster_plans', 2);
    $this->assertDatabaseHas('roster_plans', ['nik' => '001']);
    $this->get('/companies/'.fixtureKey('companies', 2).'/roster')->assertForbidden();
});
