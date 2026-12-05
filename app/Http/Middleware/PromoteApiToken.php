<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Some clients (Lightroom's multipart upload) may not deliver the Authorization header.
 * They can send the same token in an X-Paphoto-Token header or an access_token form
 * field instead; it is promoted to a bearer token so Sanctum can read it.
 */
class PromoteApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() === null) {
            $token = $request->header('X-Paphoto-Token') ?: $request->post('access_token');

            if (is_string($token) && trim($token) !== '') {
                $request->headers->set('Authorization', 'Bearer '.trim($token));
            }
        }

        return $next($request);
    }
}
