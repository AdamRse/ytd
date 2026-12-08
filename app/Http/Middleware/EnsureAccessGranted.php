<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Bloque toute requête dont la session n'a pas été autorisée par le mot de passe partagé.
final class EnsureAccessGranted
{
    public const string SESSION_KEY = 'ytd.granted';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get(self::SESSION_KEY) === true) {
            return $next($request);
        }

        // Requêtes fetch (JSON) et EventSource (SSE) : 401 au lieu d'une redirection.
        if ($request->expectsJson() || str_contains((string) $request->header('Accept'), 'text/event-stream')) {
            return response()->json(['message' => __('ytd.auth.unauthenticated')], Response::HTTP_UNAUTHORIZED);
        }

        return redirect()->guest(route('login'));
    }
}
