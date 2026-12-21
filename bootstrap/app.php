<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\EnsureModuleAccess::class,
            \App\Http\Middleware\LogAppActivity::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response, \Throwable $exception, \Illuminate\Http\Request $request) {
            if ($response->getStatusCode() === 403) {
                $message = $exception->getMessage() ?: 'You do not have permission to access this module or resource.';
                \App\Services\AppActivityLogger::logSecurity403($request, $message);

                if ($request->expectsJson() || $request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => $message,
                    ], 403);
                }

                $ip = \App\Services\AppActivityLogger::resolveClientIp($request);
                $location = \App\Services\AppActivityLogger::resolveLocation($ip, $request);
                $routeName = $request->route()?->getName() ?? '';
                $moduleKey = $routeName ? (explode('.', $routeName)[0] ?? '') : (explode('/', trim($request->path(), '/'))[0] ?? '');

                return \Inertia\Inertia::render('Errors/403', [
                    'status' => 403,
                    'message' => $message,
                    'requested_url' => '/' . ltrim($request->path(), '/'),
                    'module_key' => $moduleKey,
                    'ip_address' => $ip,
                    'location' => $location,
                    'timestamp' => now()->toDateTimeString(),
                ])->toResponse($request)->setStatusCode(403);
            }

            if ($response->getStatusCode() === 419) {
                if ($request->header('X-Inertia')) {
                    return \Inertia\Inertia::location(route('login'));
                }
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Your session has expired. Please log in again.',
                        'redirect' => route('login'),
                    ], 419);
                }
                return redirect()->guest(route('login'))->with('error', 'Your session has expired. Please log in again.');
            }
            return $response;
        });
    })->create();
