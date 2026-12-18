<?php

namespace App\Http\Controllers;

use App\Http\Requests\RuleRequest;
use App\Services\RuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CFG-01–03, CORP-01 */
class RuleController extends Controller
{
    public function __construct(private RuleService $rules) {}

    public function index(Request $request, string $company): View
    {
        return view('rules', $this->rules->page($request->user(), $company));
    }

    public function store(RuleRequest $request, string $company): RedirectResponse
    {
        $this->rules->publish($request->user(), $company, $request->validated());

        return back()->with('notice', 'Rule version saved.');
    }

    public function delegate(RuleRequest $request, string $company, string $document): RedirectResponse
    {
        $this->rules->delegate($request->user(), $company, $document, $request->validated());

        return back()->with('notice', 'Current stage reassigned to the saved substitute.');
    }

    public function toggle(Request $request, string $company): RedirectResponse
    {
        $this->rules->toggle($request->user(), $company);

        return back()->with('notice', 'Company status updated.');
    }
}
