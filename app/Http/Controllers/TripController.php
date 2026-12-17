<?php

namespace App\Http\Controllers;

use App\Http\Requests\TripRequest;
use App\Services\TripService;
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
        return to_route('trips.show', $this->service->create($request->user(), $request->validated('company')));
    }

    public function show(Request $request, int $trip): View
    {
        return view('trip', $this->service->detail($request->user(), $trip));
    }

    public function save(TripRequest $request, int $trip): array
    {
        return $this->service->save($request->user(), $trip, $request->validated());
    }

    public function upload(TripRequest $request, int $trip): array
    {
        return ['proof' => $this->service->upload($request->user(), $trip, $request->validated('leg'), $request->validated('file'))];
    }

    public function submit(TripRequest $request, int $trip): array
    {
        return $this->service->submit($request->user(), $trip, $request->validated());
    }
}
