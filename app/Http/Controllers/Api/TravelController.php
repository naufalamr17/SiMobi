<?php

namespace App\Http\Controllers\Api;

use App\Helpers\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeRequest;
use App\Http\Requests\DecisionRequest;
use App\Http\Requests\ReviewRequest;
use App\Http\Resources\TripStatusResource;
use App\Repositories\Directory;
use App\Services\ChangeService;
use App\Services\TripService;
use App\Services\Workflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TravelController extends Controller
{
    /** tripStatus · submitting staff · TripStatusResource */
    public function status(Request $request, string $id, TripService $service): JsonResponse
    {
        $resource = new TripStatusResource($service->detail($request->user(), $id));

        return ApiResponse::success($resource->resolve($request), 'Trip status');
    }

    /** ticketDecision · assigned approver · DecisionRequest */
    public function ticket(DecisionRequest $request, string $id, Workflow $service): JsonResponse
    {
        return ApiResponse::success($service->decide($request->user(), $id, $request->validated(), true), 'Decision recorded', 201);
    }

    /** proposeChange · record owner · ChangeRequest */
    public function propose(ChangeRequest $request, ChangeService $service): JsonResponse
    {
        return ApiResponse::success($service->propose($request->user(), $request->validated()), 'Change submitted', 201);
    }

    /** reviewChange · eligible admin · ReviewRequest */
    public function review(ReviewRequest $request, string $id, ChangeService $service): JsonResponse
    {
        return ApiResponse::success($service->decide($request->user(), $id, $request->validated()), 'Review saved', 201);
    }

    public function documentation(Request $request, Directory $directory): View|JsonResponse
    {
        abort_unless($directory->memberships($request->user())->contains(fn (object $company) => in_array('docs', $company->permissions, true)), 403);

        return $request->routeIs('api.schema') ? response()->json(config('openapi')) : view('api-documentation');
    }
}
