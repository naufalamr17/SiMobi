<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangeRequest;
use App\Http\Requests\ReviewRequest;
use App\Services\ChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CHG-01–04 */
class ChangeController extends Controller
{
    public function __construct(private ChangeService $service) {}

    public function index(Request $request): View
    {
        return view('changes', $this->service->listing($request->user(), $request->routeIs('changes.review'), $request->integer('company')));
    }

    public function draft(ChangeRequest $request): array
    {
        return $this->service->draft($request->user(), $request->validated());
    }

    public function evidence(Request $request, int $change, int $proof): StreamedResponse
    {
        return $this->service->evidence($request->user(), $change, $proof);
    }

    public function store(ChangeRequest $request): RedirectResponse
    {
        $result = $this->service->propose($request->user(), $request->validated());

        return to_route('changes.index')->with('notice', 'Change #'.$result['id'].' submitted.');
    }

    public function decide(ReviewRequest $request, int $change): RedirectResponse
    {
        $result = $this->service->decide($request->user(), $change, $request->validated());

        return back()->with('notice', 'Change #'.$change.' · '.$result['status']);
    }
}
