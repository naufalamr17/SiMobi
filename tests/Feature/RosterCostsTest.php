<?php

use App\Repositories\Directory;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function (): void {
    $this->staff = staffMember(1, ['maintain', 'override', 'export']);
    $this->other = staffMember(1, ['maintain']);
    $outside = staffMember(2, ['maintain']);
    $this->actingAs($this->staff);
    foreach (['Roster', 'Roster', 'Onsite', 'Onsite'] as $i => $type) {
        $owner = $i === 3 ? $outside : $this->staff;
        $id = assignedTicket($owner, $owner, $i === 3 ? 2 : 1);
        DB::table('trips')->where('id', fixtureKey('trips', $i + 1))->update(['reason' => $type === 'Roster' ? 'Cuti Roster' : 'Onsite', 'submitted_at' => '2026-12-20 09:00:00']);
        DB::table('documents')->where('id', $id)->update(['nik' => '001', 'type' => $type === 'Roster' ? 'Roster' : 'Flight', 'status' => $type === 'Roster' ? 'approved' : 'complete', 'actual_price' => $type === 'Roster' ? null : 780000, 'departure' => ['2027-01-01', '2027-01-18', '2027-02-01', '2027-01-20'][$i]]);
    }
    $this->url = '/companies/'.fixtureKey('companies', 1).'/roster';
    $this->input = ['period' => '2027-01', 'direction' => 'Onsite', 'actual' => fixtureKey('documents', 2), 'reason' => 'Return from leave'];
});

test('standalone Onsite travel matches only one leave in the correct company and exports once', function (): void {
    $this->post($this->url.'/cost', $this->input + ['ticket' => fixtureKey('documents', 4)])->assertNotFound();
    $this->post($this->url.'/cost', $this->input + ['ticket' => fixtureKey('documents', 3)])->assertSessionHasNoErrors();
    $this->post($this->url.'/cost', array_replace($this->input, ['actual' => fixtureKey('documents', 1), 'ticket' => fixtureKey('documents', 3)]))->assertNotFound();
    $page = $this->get($this->url.'?period=2027-01')->assertOk()->assertSee('780,000')->assertSee('2027-02-01');
    expect($page->viewData('unmatched')[fixtureKey('documents', 1)]->travel['Onsite']['amount'])->toBeNull();
    $response = $this->get($this->url.'/export?period=2027-01')->assertDownload('Roster-MLP-2027-01.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'roster');
    try {
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        expect($sheet->getHighestDataRow())->toBe(3)->and($sheet->getCell('C2')->getValue())->toBe('001')
            ->and($sheet->getCell('Q2')->getValue())->toBeNull()->and($sheet->getCell('Q3')->getValue())->toBe(780000);
    } finally {
        unlink($path);
    }
    $this->actingAs($this->other)->get($this->url.'/export?period=2027-01')->assertForbidden();
});

test('manual prices require override and reason and never supersede a zero ticket cost', function (): void {
    $input = $this->input + ['departure' => '2027-01-29', 'amount' => 200000];
    $this->actingAs($this->other)->post($this->url.'/cost', $input)->assertForbidden();
    $this->actingAs($this->staff)->post($this->url.'/cost', array_replace($input, ['reason' => '']))->assertSessionHasErrors('reason');
    $this->post($this->url.'/cost', $input)->assertSessionHasNoErrors();
    $this->get($this->url.'?period=2027-01')->assertSee('200,000');
    $actual = DB::table('documents')->find(fixtureKey('documents', 2));
    app(Directory::class)->save('documents', ['trip_id' => fixtureKey('trips', 2), 'participant' => $actual->participant, 'branch' => 'HO', 'nik' => '001', 'type' => 'Flight', 'traveler' => 'Passenger', 'departure' => '2027-02-02', 'amount' => 900000, 'status' => 'complete', 'actual_price' => 0, 'snapshot' => '{}', 'route' => '[]', 'is_return' => true, 'ticket_reason' => 'Onsite']);
    $this->post($this->url.'/cost', $input)->assertSessionHasErrors('amount');
    $this->get($this->url.'?period=2027-01')->assertSee('IDR 0')->assertDontSee('200,000');
    $this->assertDatabaseCount('roster_costs', 1);
});
