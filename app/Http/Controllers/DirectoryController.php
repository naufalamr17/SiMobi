<?php

namespace App\Http\Controllers;

use App\Http\Requests\DirectoryRequest;
use App\Http\Requests\EmployeeBatchRequest;
use App\Http\Requests\MembershipRequest;
use App\Http\Requests\RoleMatrixRequest;
use App\Services\DirectoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CORP-01, EMP-01 */
class DirectoryController extends Controller
{
    public function __construct(private DirectoryService $service) {}

    public function index(Request $request): View
    {
        return view('directory', ['records' => $this->service->companies($request->user(), $request->string('q'), $request->string('status'))]);
    }

    public function company(DirectoryRequest $request, ?string $company = null): RedirectResponse
    {
        $this->service->saveCompany($request->user(), $company, $request->validated());

        return to_route('companies.index')->with('notice', 'Company saved.');
    }

    public function staff(Request $request, ?string $company = null): View
    {
        $filters = $request->validate(['company' => 'nullable|uuid', 'edit' => 'nullable|uuid', 'q' => 'nullable|string|max:100']);

        return view('memberships', $this->service->staff($request->user(), $company ?? $filters['company'] ?? null, $filters));
    }

    public function staffExport(Request $request, string $company): StreamedResponse
    {
        return $this->service->staffExport($request->user(), $company);
    }

    public function roles(RoleMatrixRequest $request, string $company): RedirectResponse
    {
        $this->service->saveRoles($request->user(), $company, $request->validated());

        return to_route('workspace.users.index', ['company' => $company])->with('notice', 'Role access updated.');
    }

    public function grant(MembershipRequest $request, string $company): RedirectResponse
    {
        $this->service->grant($request->user(), $company, $request->validated());

        return to_route('workspace.users.index', ['company' => $company])->with('notice', 'Company access updated.');
    }

    public function batch(EmployeeBatchRequest $request, string $company): RedirectResponse
    {
        $count = $this->service->batch($request->user(), $company, $request->validated('file'));

        return back()->with('notice', "$count employees added.");
    }

    public function export(Request $request, string $company): StreamedResponse
    {
        return $this->service->export($request->user(), $company, $request->string('q'));
    }

    public function employees(Request $request, ?string $company = null): View
    {
        $filters = $request->validate(['company' => 'nullable|uuid', 'edit' => 'nullable|uuid', 'q' => 'nullable|string|max:100']);

        return view('directory', $this->service->employees($request->user(), $company ?? $filters['company'] ?? null, $filters));
    }

    public function employee(DirectoryRequest $request, string $company, ?string $employee = null): RedirectResponse
    {
        $this->service->saveEmployee($request->user(), $company, $employee, $request->validated());

        return to_route('employees.index', ['company' => $company])->with('notice', 'Employee saved.');
    }
}
