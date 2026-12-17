<?php

use App\Services\RuleService;

test('EMAS is distinct from MLP and its admin cannot activate incomplete rules', function (): void {
    $staff = staffMember(2, ['admin', 'activate']);
    $this->assertDatabaseHas('companies', ['id' => 2, 'code' => 'EMAS']);
    $this->actingAs($staff)->get('/companies/2/rules')->assertOk()->assertSee('EMAS');
    $this->post('/companies/2/status')->assertSessionHasErrors('status');
    $this->get('/companies/1/rules')->assertForbidden();
    $this->assertDatabaseHas('companies', ['id' => 2, 'status' => 'draft']);
});

test('publication freezes routes and uses the upper band at the threshold', function (): void {
    $admin = staffMember(1, ['admin', 'activate']);
    $first = staffMember(1, ['approve']);
    $last = staffMember(1, ['approve']);
    $input = sampleRules($first->id);
    $input['routes']['High'] = [$first->id, $last->id];
    $this->actingAs($admin)->post('/companies/1/rules', $input)->assertSessionHasNoErrors();
    $this->post('/companies/1/status')->assertSessionHasNoErrors();
    $this->post('/companies/1/rules', $input)->assertSessionHasErrors('effective');
    $this->assertDatabaseHas('companies', ['id' => 1, 'status' => 'active']);
    $service = app(RuleService::class);
    expect($service->route($input, 'Flight', 999999))->toBe([$first->id]);
    expect($service->route($input, 'Flight', 1000000))->toBe([$first->id, $last->id]);
});
