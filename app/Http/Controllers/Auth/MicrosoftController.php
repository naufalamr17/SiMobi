<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Repositories\Directory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** IAM-01 */
class MicrosoftController extends Controller
{
    public function login(Request $request, Directory $directory): RedirectResponse
    {
        $settings = config('services.microsoft');
        $tenant = $settings['tenant'];
        abort_unless(Str::isUuid($tenant ?? '') && $settings['client_id'] && $settings['secret'], 404);
        $endpoint = "https://login.microsoftonline.com/$tenant/oauth2/v2.0/";
        $params = ['client_id' => $settings['client_id'], 'redirect_uri' => route('microsoft'), 'scope' => 'https://graph.microsoft.com/User.Read'];
        if (! $request->hasAny(['code', 'error'])) {
            $verifier = Str::random(64);
            $request->session()->put('oauth', ['state' => $state = Str::random(48), 'verifier' => $verifier]);

            return redirect()->away($endpoint.'authorize?'.http_build_query($params + [
                'state' => $state, 'response_type' => 'code', 'code_challenge_method' => 'S256',
                'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            ]));
        }
        $oauth = $request->session()->pull('oauth');
        abort_unless($oauth && is_string($request->state) && hash_equals($oauth['state'], $request->state) && is_string($request->code), 403);
        $token = Http::asForm()->timeout(12)->post($endpoint.'token', $params + [
            'client_secret' => $settings['secret'], 'grant_type' => 'authorization_code', 'code' => $request->code, 'code_verifier' => $oauth['verifier'],
        ])->json('access_token');
        abort_unless($token, 403);
        $id = Http::withToken($token)->timeout(12)->get('https://graph.microsoft.com/v1.0/me', ['$select' => 'id'])->json('id');
        abort_unless(Str::isUuid($id ?? '') && ($user = $directory->account(strtolower($tenant.'/'.$id))), 403);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }
}
