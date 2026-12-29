<?php

namespace App\Http\Controllers;

use App\Http\Requests\HistoryRequest;
use App\Services\AdminHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CORP-01, IAM-02 */
class HistoryController extends Controller
{
    public function __construct(private AdminHistory $history) {}

    public function index(Request $request, ?string $company = null): View
    {
        $filters = $request->validate(['company' => 'nullable|uuid', 'q' => 'nullable|string|max:100']);

        return view('history', $this->history->listing($request->user(), $company ?? $filters['company'] ?? null, $filters['q'] ?? '', $request->boolean('deleted')));
    }

    public function destroy(HistoryRequest $request, string $company, string $subject, string $record): RedirectResponse
    {
        $this->history->remove($request->user(), $company, $subject, $record, $request->validated('reason'));

        if ($subject === 'trips') {
            return to_route('trips.index')->with('notice', 'Draft deleted. Restore it from Activity log & restore under Deleted records.');
        }

        return to_route('history.company', [$company, 'deleted' => 1])->with('notice', 'Deleted. Restore from Activity log under Deleted records.');
    }

    public function undo(HistoryRequest $request, string $company, string $audit): RedirectResponse
    {
        $this->history->undo($request->user(), $company, $audit, $request->validated('reason'));

        return back()->with('notice', 'Previous values restored. The original action remains in the log.');
    }
}
