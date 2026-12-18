<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActualConditionRequest;
use App\Http\Requests\DecisionRequest;
use App\Http\Requests\LinkedTicketRequest;
use App\Http\Requests\TaskFilter;
use App\Services\ChangeService;
use App\Services\LinkedTicketService;
use App\Services\Workflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** TASK-01–02, APR-02, TKT-02 */
class TaskController extends Controller
{
    public function __construct(private Workflow $workflow) {}

    public function index(TaskFilter $request, ChangeService $changes): View
    {
        $data = $this->workflow->index($request->user(), $request->validated(), $request->routeIs('tasks.index'));
        $data['reviewCount'] = $data['tasks'] && ! array_filter($request->only(['type', 'stage', 'q', 'from', 'to', 'status'])) ? $changes->listing($request->user(), true, $request->validated('company'))['items']->count() : 0;

        return view('tasks', $data);
    }

    public function show(Request $request, string $document): View
    {
        return view('task', $this->workflow->detail($request->user(), $document));
    }

    public function file(Request $request, string $document, string $kind): StreamedResponse
    {
        return $this->workflow->file($request->user(), $document, $kind);
    }

    public function actual(ActualConditionRequest $request, string $document): RedirectResponse
    {
        $this->workflow->actual($request->user(), $document, $request->validated());

        return back()->with('notice', 'Actuals saved.');
    }

    public function link(LinkedTicketRequest $request, string $document, LinkedTicketService $service): RedirectResponse
    {
        $id = $service->create($request->user(), $document, $request->validated());

        return to_route('records.index')->with('notice', "Ticket #$id submitted.");
    }

    public function store(DecisionRequest $request, string $document): RedirectResponse
    {
        $this->workflow->decide($request->user(), $document, $request->validated());

        return to_route('tasks.index', $request->only(['q', 'type', 'stage', 'status', 'company', 'from', 'to', 'page']))->with('notice', 'Decision saved.');
    }
}
