<?php

namespace App\Http\Controllers;

use App\Http\Requests\RosterRequest;
use App\Services\ReportService;
use App\Services\RosterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ROS-01–02 */
class RosterController extends Controller
{
    public function __construct(private RosterService $service) {}

    public function index(RosterRequest $request, string $company): View
    {
        return view('roster', $this->service->index($request->user(), $company, $request->validated()));
    }

    public function export(RosterRequest $request, string $company, ReportService $reports): StreamedResponse
    {
        return $this->service->export($request->user(), $company, $request->validated(), $reports);
    }

    public function preview(RosterRequest $request, string $company): View
    {
        $data = $request->validated();

        return view('roster', $this->service->preview($request->user(), $company, $data) + $this->service->index($request->user(), $company, $data));
    }

    public function store(RosterRequest $request, string $company): RedirectResponse
    {
        $data = $request->validated();
        $message = $this->service->save($request->user(), $company, $data);

        return to_route('roster.index', [$company, 'period' => $data['period']])->with('notice', $message);
    }
}
