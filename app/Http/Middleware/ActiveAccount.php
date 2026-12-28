<?php

namespace App\Http\Middleware;

use App\Services\AdminHistory;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ActiveAccount
{
    public function __construct(private AdminHistory $history) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403);
        }

        $actor = $request->user();
        $response = $next($request);
        $actor ??= $request->user();
        if ($actor && ($response->isSuccessful() || $response->isRedirection()) && ! $request->routeIs('history.index', 'history.company', 'trips.session')) {
            $this->history->activity($actor, $request);
        }

        return $response;
    }
}
