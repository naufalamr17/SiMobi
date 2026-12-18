<?php

use Illuminate\Support\Facades\Route;

test('API envelopes cover rejected, valid and stale decisions and protected documentation', function (): void {
    $owner = staffMember(2, ['submit']);
    $actor = staffMember(2, ['approve', 'docs']);
    $id = assignedTicket($owner, $actor, 2);
    $url = "/api/v2/tickets/$id/decisions";
    $data = ['revision' => 1, 'decision' => 'approve'];
    $this->getJson('/api/v2/trips/'.fixtureKey('trips', 1).'/status')->assertUnauthorized()->assertJsonPath('success', false);
    $this->actingAs($owner)->getJson('/api/v2/trips/'.fixtureKey('trips', 1).'/status')->assertJsonPath('data.company', 'EMAS');
    $this->getJson('/api/openapi.json')->assertForbidden();
    $this->postJson($url, $data)->assertForbidden()->assertJsonPath('success', false);
    $this->actingAs($actor)->postJson($url, [])->assertUnprocessable()->assertJsonStructure(['success', 'message', 'data' => ['errors']]);
    $this->postJson($url, $data)->assertCreated()->assertJsonPath('data.status', 'awaiting_ticket');
    $this->postJson($url, $data)->assertConflict()->assertJsonPath('success', false);
    $this->assertDatabaseCount('decisions', 1);
    $paths = $this->getJson('/api/openapi.json')->assertOk()->json('paths');
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'api/v2/')) {
            expect($paths['/'.$route->uri()][strtolower($route->methods()[0])]['operationId'])->toBe($route->getName());
        }
    }
});
