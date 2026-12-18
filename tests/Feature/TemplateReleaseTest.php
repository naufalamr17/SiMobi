<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\PhpWord;

test('immutable templates require a release reference and only the final decision signs', function (): void {
    $disk = Storage::fake('local');
    $owner = staffMember(1, ['admin', 'submit', 'override']);
    DB::table('memberships')->where('user_id', $owner->id)->update(['branches' => '["*"]']);
    $first = staffMember(1, ['approve']);
    $signer = staffMember(1, ['approve']);
    $admin = staffMember(1, ['admin']);
    $this->actingAs($owner)->post('/companies/'.fixtureKey('companies', 1).'/rules', sampleRules($signer->id))->assertSessionHasNoErrors();
    $disk->makeDirectory('templates/MLP/draft');
    $word = new PhpWord;
    $word->addSection()->addText('${No} ${Name} ${NIK} ${Position} ${Start} ${End} ${Destination} ${Purpose} ${Region} ${Sign} ${Date}');
    $word->save($disk->path('templates/MLP/draft/STPD.docx'));
    $book = new Spreadsheet;
    $book->getActiveSheet()->setCellValue('A48', 'Name');
    (new Xlsx($book))->save($disk->path('templates/MLP/draft/FPD.xlsx'));
    $files = fn (): array => ['stpd' => UploadedFile::fake()->createWithContent('form.docx', $disk->get('templates/MLP/draft/STPD.docx')),
        'fpd' => UploadedFile::fake()->createWithContent('form.xlsx', $disk->get('templates/MLP/draft/FPD.xlsx')), 'reference' => 'Synthetic HR & Finance approval', 'approved' => '1'];
    $url = '/companies/'.fixtureKey('companies', 1).'/rules/'.fixtureKey('travel_rules', 1).'/templates';
    $this->actingAs($admin)->post($url, $files())->assertForbidden();
    $this->actingAs($owner)->post($url, array_replace($files(), ['approved' => 0]))->assertSessionHasErrors('approved');
    $this->post($url, array_replace($files(), ['stpd' => UploadedFile::fake()->createWithContent('fake.docx', 'invalid')]))->assertSessionHasErrors('stpd');
    $this->post($url, $files())->assertSessionHasNoErrors();
    $this->assertDatabaseCount('document_templates', 1);
    $this->post($url, $files())->assertConflict();
    $id = assignedTicket($owner, $first);
    DB::table('trips')->update(['numbers' => json_encode(['STPD' => '001/S']), 'travel_rule_id' => fixtureKey('travel_rules')]);
    $snapshot = ['person' => ['name' => 'Test', 'type' => 'Employee', 'legs' => []], 'trip' => ['start' => '2027-01-01', 'end' => '2027-01-03', 'purpose' => 'Test', 'destination' => 'Office'], 'rule' => fixtureKey('travel_rules')];
    DB::table('documents')->update(['type' => 'STPD', 'route' => json_encode([$first->id, $signer->id]), 'snapshot' => json_encode($snapshot)]);
    $this->actingAs($first)->post("/tasks/$id", ['revision' => 1, 'decision' => 'approve'])->assertRedirect();
    $this->actingAs($owner)->get("/documents/$id")->assertDownload("MLP-STPD-$id-DRAFT.docx");
    $this->actingAs($signer)->post("/tasks/$id", ['revision' => 2, 'decision' => 'approve'])->assertRedirect();
    DB::table('users')->where('id', $signer->id)->update(['name' => 'Later name']);
    $response = $this->actingAs($owner)->get("/documents/$id")->assertDownload("MLP-STPD-$id-Approved.docx");
    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $xml = $zip->getFromName('word/document.xml');
    $zip->close();
    expect(html_entity_decode(strip_tags($xml)))->toContain($signer->name, '001/S')->not->toContain('Later name');
    $hash = DB::table('document_templates')->value('stpd_hash');
    $disk->put('templates/MLP/'.fixtureKey('travel_rules')."/$hash.docx", 'modified');
    $this->get("/documents/$id")->assertSessionHasErrors('template');
});
