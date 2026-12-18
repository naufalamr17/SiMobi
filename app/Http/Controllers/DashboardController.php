<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Services\ChangeService;
use App\Services\DashboardService;
use App\Services\TripService;
use App\Services\Workflow;
use Illuminate\View\View;

/** UX-01, TASK-01 */
class DashboardController extends Controller
{
    public function __invoke(ReportRequest $request, DashboardService $dashboard, Workflow $workflow, ChangeService $changes, TripService $trips): View
    {
        $user = $request->user();
        $inbox = $workflow->index($user, [], true);
        $reviews = $changes->listing($user, true);
        $mine = $trips->index($user);

        return view('dashboard', [
            'companies' => $inbox['companies'], 'tasks' => $inbox['rows'], 'changes' => $reviews['items'], 'trips' => $mine['trips'],
            'overview' => $dashboard->overview($user, $inbox['companies'], $request->validated()),
            'canSubmit' => $mine['companies']->contains('status', 'active'),
        ]);
    }
}
