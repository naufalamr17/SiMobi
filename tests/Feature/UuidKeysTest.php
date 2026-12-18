<?php

use App\Models\User;
use App\Repositories\Directory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

it('persists UUID primary and foreign keys and rejects numeric URLs', function (): void {
    $company = DB::table('companies')->where('code', 'MLP')->first();
    $user = User::factory()->create();
    $repository = app(Directory::class);
    $repository->provision($user, $company, null, ['admin'], ['*'], true);
    $link = DB::table('memberships')->first();
    expect(Str::isUuid($company->id))->toBeTrue()
        ->and(Str::isUuid($user->id))->toBeTrue()
        ->and(Str::isUuid($link->id))->toBeTrue()
        ->and($link->company_id)->toBe($company->id)
        ->and($link->user_id)->toBe($user->id);
    $this->actingAs($user)->get("/companies/$company->id/staff")->assertOk();
    $this->get('/companies/1/staff')->assertNotFound();
});
