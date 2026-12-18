<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * fetch() follows a 301/302 with the original method, so a DELETE answered
 * with back() is sent again to the page it came from — for an event page that
 * is DELETE /events/{id}. Inertia only rewrites this for its own requests;
 * this covers every other caller.
 */
class SeeOtherAfterWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true)
            && in_array($response->getStatusCode(), [301, 302], true)) {
            $response->setStatusCode(303);
        }

        return $response;
    }
}
