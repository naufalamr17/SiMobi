<?php

use App\Services\RuleService;

test('EMAS is distinct from MLP and its admin cannot activate incomplete rules', function (): void {
    $staff = staffMember(2, ['admin', 'activate']);
    $this->assertDatabaseHas('companies', ['id' => fixtureKey('companies', 2), 'code' => 'EMAS']);
    $this->actingAs($staff)->get('/companies/'.fixtureKey('companies', 2).'/rules')->assertOk()->assertSee('EMAS');
    $this->post('/companies/'.fixtureKey('companies', 2).'/status')->assertSessionHasErrors('status');
    $this->get('/companies/'.fixtureKey('companies', 1).'/rules')->assertForbidden();
    $this->assertDatabaseHas('companies', ['id' => fixtureKey('companies', 2), 'status' => 'draft']);
});

test('publication freezes routes and uses the upper band at the threshold', function (): void {
    $admin = staffMember(1, ['admin', 'activate']);
    $first = staffMember(1, ['approve']);
    $last = staffMember(1, ['approve']);
    $input = sampleRules($first->id);
    $input['routes']['High'] = [$first->id, $last->id];
    $this->actingAs($admin)->post('/companies/'.fixtureKey('companies', 1).'/rules', $input)->assertSessionHasNoErrors();
    $this->get('/companies/'.fixtureKey('companies', 1).'/rules')->assertOk()
        ->assertSee('Version history')->assertSee($first->name)->assertSee($last->name)
        ->assertDontSee('#'.$first->id)->assertDontSee('#'.fixtureKey('travel_rules'))->assertDontSee('<details class="card"', false);
    $this->post('/companies/'.fixtureKey('companies', 1).'/status')->assertSessionHasNoErrors();
    $this->post('/companies/'.fixtureKey('companies', 1).'/rules', $input)->assertSessionHasErrors('effective');
    $this->assertDatabaseHas('companies', ['id' => fixtureKey('companies', 1), 'status' => 'active']);
    $service = app(RuleService::class);
    expect($service->route($input, 'Flight', 999999))->toBe([$first->id]);
    expect($service->route($input, 'Flight', 1000000))->toBe([$first->id, $last->id]);
});
