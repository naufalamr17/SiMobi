<?php

namespace App\Http\Controllers;

use App\Repositories\Notices;
use App\Services\NoticeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NoticeController extends Controller
{
    public function index(Request $request, Notices $notices): View
    {
        $entries = $notices->inbox($request->user())->latest('n.id')->paginate(20);

        return view('notices', compact('entries'));
    }

    public function open(Request $request, string $notice, Notices $notices, NoticeService $service): RedirectResponse
    {
        $query = $notices->inbox($request->user())->where('n.id', $notice);
        $entry = $query->firstOrFail();
        $payload = decrypt($entry->payload);
        if (! $entry->read_at) {
            $query->whereNull('n.read_at')->update(['n.read_at' => now()]);
        }
        if (! $service->recipient($entry, $payload)) {
            return back()->with('notice', 'This assignment is no longer available.');
        }

        return to_route($payload['route'], $payload['parameters']);
    }
}
