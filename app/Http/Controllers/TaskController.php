<?php

namespace App\Http\Controllers;

use App\Http\Requests\DecisionRequest;
use App\Http\Requests\LinkedTicketRequest;
use App\Http\Requests\TaskFilter;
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

    public function index(TaskFilter $request): View
    {
        return view('tasks', $this->workflow->index($request->user(), $request->validated(), $request->routeIs('tasks.index')));
    }

    public function show(Request $request, int $document): View
    {
        return view('task', $this->workflow->detail($request->user(), $document));
    }

    public function file(Request $request, int $document, string $kind): StreamedResponse
    {
        return $this->workflow->file($request->user(), $document, $kind);
    }

    public function link(LinkedTicketRequest $request, int $document, LinkedTicketService $service): RedirectResponse
    {
        $id = $service->create($request->user(), $document, $request->validated());

        return to_route('records.index')->with('notice', "Ticket #$id submitted.");
    }

    public function store(DecisionRequest $request, int $document): RedirectResponse
    {
        $this->workflow->decide($request->user(), $document, $request->validated());

        return to_route('tasks.index', $request->only(['q', 'type', 'stage', 'status', 'company', 'from', 'to', 'page']))->with('notice', 'Decision saved.');
    }
}
