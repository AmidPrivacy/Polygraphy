<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anonymous identity for the API: the client sends X-Session-Token; when it is
 * missing or malformed a new one is issued and returned in the same header.
 */
final class ResolveSessionToken
{
    public const HEADER = 'X-Session-Token';

    private const ATTRIBUTE = 'session_token';

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->header(self::HEADER);

        if (preg_match('/^[A-Za-z0-9]{40,128}$/', $token) !== 1) {
            $token = Str::random(64);
        }

        $request->attributes->set(self::ATTRIBUTE, $token);

        $response = $next($request);
        $response->headers->set(self::HEADER, $token);

        return $response;
    }

    public static function of(Request $request): string
    {
        return (string) $request->attributes->get(self::ATTRIBUTE);
    }
}
