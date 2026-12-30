<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Social\X;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class XController extends Controller
{
    public function __construct()
    {
        $this->middleware(Authenticate::class);
        $this->middleware(function (Request $request, $next) {
            abort_unless($request->user()->isAdmin() && ! $request->user()->isBanned(), 403);
            abort_unless(config('lio.x.client_id') && config('lio.x.client_secret'), 404);

            return $next($request);
        });
    }

    public function connect(Request $request): RedirectResponse
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('x.oauth', compact('state', 'verifier'));

        return redirect()->away('https://x.com/i/oauth2/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('lio.x.client_id'),
            'redirect_uri' => route('auth.x'),
            'scope' => 'tweet.read tweet.write users.read offline.access',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request, X $x): RedirectResponse
    {
        $oauth = $request->session()->pull('x.oauth');
        $state = $request->query('state');
        abort_unless($oauth && is_string($state) && hash_equals($oauth['state'], $state), 403);

        $code = $request->query('code');

        if (is_string($code) && rescue(fn () => $x->connect($code, $oauth['verifier']))) {
            $this->success('Connected @laravelio for article publishing.');
        } else {
            $this->error('Could not connect X. Please authorize @laravelio.');
        }

        return redirect()->route('home');
    }
}
