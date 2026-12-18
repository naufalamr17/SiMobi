<?php

use Illuminate\Http\UploadedFile;

test('CSV employee import preserves NIK, normalizes phones and rolls back invalid rows', function (): void {
    $operator = staffMember(1, ['maintain', 'export']);
    $header = "nik,name,branch,position,organization,grade,phone,poh,accommodation\n";
    $row = "000123,New Employee,HO,Staff,IT,A,081234567890,Jakarta,Plane\n";
    $url = '/companies/'.fixtureKey('companies', 1).'/employees/batch';
    $this->actingAs($operator)->post($url, ['file' => UploadedFile::fake()->createWithContent('employees.csv', $header.$row.$row)])->assertSessionHasErrors();
    $this->assertDatabaseCount('employees', 1);
    $this->post($url, ['file' => UploadedFile::fake()->createWithContent('employees.csv', $header.$row)])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('employees', ['nik' => '000123', 'phone' => '+6281234567890']);
    $this->get('/companies/'.fixtureKey('companies', 1).'/employees?q=123')->assertOk()->assertSee('New Employee');
    $this->get('/companies/'.fixtureKey('companies', 1).'/employees/export?q=123')->assertDownload('MLP-employees.xlsx');
    $this->get('/companies/'.fixtureKey('companies', 2).'/employees/export')->assertForbidden();
});
