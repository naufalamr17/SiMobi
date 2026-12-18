<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\TemplateProcessor;

test('private office previews use saved identity and payment and require scope', function (): void {
    $disk = Storage::fake('local');
    $disk->makeDirectory('templates/MLP/draft');
    $owner = staffMember(1, ['submit']);
    $actor = staffMember(1, ['approve']);
    $id = assignedTicket($owner, $actor);
    DB::table('trips')->update(['numbers' => json_encode(['FPD' => '001/F', 'STPD' => '001/S'])]);
    $snapshot = ['person' => ['name' => 'Example', 'type' => 'Employee', 'legs' => [], 'costs' => ['pocket' => 150000, 'meals' => 240000, 'advance' => 0]], 'trip' => ['start' => '2027-01-01', 'end' => '2027-01-03', 'purpose' => 'Test', 'destination' => 'Office']];
    DB::table('documents')->update(['type' => 'FPD', 'amount' => 390000, 'nik' => '001', 'snapshot' => json_encode($snapshot)]);
    $template = $disk->path('templates/MLP/draft/FPD.xlsx');
    $reference = storage_path('app/private/templates/MLP/draft/FPD.xlsx');
    if (is_file($reference)) {
        copy($reference, $template);
    } else {
        (new Xlsx(new Spreadsheet))->save($template);
    }
    $response = $this->actingAs($owner)->get("/documents/$id")->assertDownload("MLP-FPD-$id-DRAFT.xlsx");
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
    expect($sheet->getCell('B18')->getValue())->toBe('001');
    expect((int) $sheet->getCell('B38')->getValue())->toBe(390000);
    DB::table('documents')->update(['type' => 'STPD']);
    $reference = storage_path('app/private/templates/MLP/draft/STPD.docx');
    $template = $disk->path('templates/MLP/draft/STPD.docx');
    if (is_file($reference)) {
        copy($reference, $template);
    } else {
        $word = new PhpWord;
        $word->addSection()->addText('${No} ${Name}');
        $word->save($template);
    }
    $response = $this->get("/documents/$id")->assertDownload("MLP-STPD-$id-DRAFT.docx");
    $letter = new TemplateProcessor($response->baseResponse->getFile()->getPathname());
    expect($letter->getVariables())->not->toContain('Name', 'No');
    $this->actingAs(staffMember(2, ['reports']))->get("/documents/$id")->assertNotFound();
});
