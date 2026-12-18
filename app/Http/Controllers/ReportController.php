<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Http\Requests\TaskFilter;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** REP-01 */
class ReportController extends Controller
{
    public function __construct(private ReportService $service) {}

    public function index(ReportRequest $request, string $company): View
    {
        return view('reports', $this->service->dashboard($request->user(), $company, $request->validated()));
    }

    public function financialExport(ReportRequest $request, string $company): StreamedResponse
    {
        return $this->service->financialExport($request->user(), $company, $request->validated());
    }

    public function budget(ReportRequest $request, string $company): RedirectResponse
    {
        $this->service->budget($request->user(), $company, $request->validated());

        return back()->with('notice', 'Budget version saved.');
    }

    public function export(TaskFilter $request): StreamedResponse
    {
        return $this->service->export($request->user(), $request->validated(), $request->routeIs('tasks.export'));
    }
}
