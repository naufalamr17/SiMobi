<?php

namespace App\Http\Controllers;

use App\Http\Requests\TripRequest;
use App\Repositories\Trips;
use App\Services\TripService;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** SUB-01–03, EXT-01–03, UX-02–04 */
class TripController extends Controller
{
    public function __construct(private TripService $service) {}

    public function index(Request $request): View
    {
        return view('trips', $this->service->index($request->user()));
    }

    public function create(TripRequest $request): RedirectResponse
    {
        return to_route('trips.show', $this->service->create($request->user(), $request->validated('company'), $request->validated('reason', 'PerDin')));
    }

    public function show(Request $request, string $trip, Trips $trips): View|RedirectResponse
    {
        try {
            $details = $this->service->detail($request->user(), $trip);
        } catch (RecordNotFoundException $exception) {
            if (! $trips->isDeletedDraft($request->user(), $trip)) {
                throw $exception;
            }

            return to_route('trips.index')->with('notice', 'This draft has been deleted.');
        }

        return view('trip', $details);
    }

    public function session(Request $request, string $trip): JsonResponse
    {
        $source = $this->service->owned($request->user(), $trip);

        return response()->json(['csrf' => csrf_token(), 'revision' => $source->revision, 'status' => $source->status])->header('Cache-Control', 'no-store');
    }

    public function copy(TripRequest $request, string $trip): array
    {
        return ['url' => route('trips.show', $this->service->copy($request->user(), $trip, $request->validated()))];
    }

    public function save(TripRequest $request, string $trip): array
    {
        return $this->service->save($request->user(), $trip, $request->validated());
    }

    public function upload(TripRequest $request, string $trip): array
    {
        return ['proof' => $this->service->upload($request->user(), $trip, $request->validated('leg'), $request->validated('file'), $request->routeIs('changes.upload'))];
    }

    public function submit(TripRequest $request, string $trip): array
    {
        return $this->service->submit($request->user(), $trip, $request->validated());
    }
}
