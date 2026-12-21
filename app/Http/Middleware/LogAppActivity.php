<?php

namespace App\Http\Middleware;

use App\Services\AppActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LogAppActivity
{
    /**
     * Handle an incoming request and record user activity telemetry.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        AppActivityLogger::logRequest($request, $response);

        return $response;
    }
}
