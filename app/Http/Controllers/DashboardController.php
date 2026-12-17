<?php

namespace App\Http\Controllers;

use App\Services\ChangeService;
use App\Services\TripService;
use App\Services\Workflow;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** UX-01, TASK-01 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, Workflow $workflow, ChangeService $changes, TripService $trips): View
    {
        $user = $request->user();
        $inbox = $workflow->index($user, [], true);
        $reviews = $changes->listing($user, true);
        $mine = $trips->index($user);

        return view('dashboard', [
            'companies' => $inbox['companies'], 'tasks' => $inbox['rows'], 'changes' => $reviews['items'], 'trips' => $mine['trips'],
            'canSubmit' => $mine['companies']->contains('status', 'active'),
        ]);
    }
}
