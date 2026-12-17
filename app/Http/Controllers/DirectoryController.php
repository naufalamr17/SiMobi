<?php

namespace App\Http\Controllers;

use App\Http\Requests\DirectoryRequest;
use App\Http\Requests\MembershipRequest;
use App\Services\DirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CORP-01, EMP-01 */
class DirectoryController extends Controller
{
    public function __construct(private DirectoryService $service) {}

    public function index(Request $request): View
    {
        return view('directory', ['records' => $this->service->companies($request->user(), $request->string('q'), $request->string('status'))]);
    }

    public function company(DirectoryRequest $request, ?int $company = null): RedirectResponse
    {
        $this->service->saveCompany($request->user(), $company, $request->validated());

        return back()->with('notice', 'Company saved.');
    }

    public function staff(Request $request, int $company): View
    {
        return view('memberships', $this->service->staff($request->user(), $company));
    }

    public function grant(MembershipRequest $request, int $company): RedirectResponse
    {
        $this->service->grant($request->user(), $company, $request->validated());

        return back()->with('notice', 'Company access updated.');
    }

    public function employees(Request $request, int $company): View
    {
        return view('directory', $this->service->employees($request->user(), $company, $request->string('q')));
    }

    public function employee(DirectoryRequest $request, int $company, ?int $employee = null): RedirectResponse
    {
        $this->service->saveEmployee($request->user(), $company, $employee, $request->validated());

        return back()->with('notice', 'Employee saved.');
    }
}
