<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class AppActivityLogger
{
    /**
     * Routes/paths to skip so background polling does not flood the activity log.
     */
    protected const IGNORED_PATH_PREFIXES = [
        'api/notifications',
        'sanctum/csrf-cookie',
        '_debugbar',
        'up',
        'build/',
        'favicon.ico',
    ];

    /**
     * Sensitive input keys to strip from metadata.
     */
    protected const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        '_token',
        'remember_token',
        'token',
    ];

    /**
     * Log an authenticated user request or action.
     */
    public static function logRequest(Request $request, Response $response): void
    {
        try {
            $user = $request->user();
            if (!$user) {
                return;
            }

            $path = ltrim($request->path(), '/');
            foreach (self::IGNORED_PATH_PREFIXES as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    return;
                }
            }

            $status = $response->getStatusCode();
            $method = strtoupper($request->method());
            $routeName = $request->route()?->getName();

            // 403s are logged with dedicated security_403 context (avoid duplicate if already logged)
            if ($status === 403 && $request->attributes->get('_activity_403_logged')) {
                return;
            }

            $eventType = match (true) {
                $status === 403 => 'security_403',
                $routeName === 'logout' => 'auth',
                in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) => 'action',
                default => 'page_view',
            };

            $moduleKey = self::inferModuleKey($routeName, $path);
            $description = self::buildDescription($eventType, $method, $routeName, $path, $status);

            self::persist($request, $user, $eventType, $moduleKey, $status, $description);
        } catch (\Throwable) {
            // Never interrupt application flow due to logging
        }
    }

    /**
     * Explicitly log a 403 Access Denied security event.
     */
    public static function logSecurity403(Request $request, string $message = ''): void
    {
        try {
            $request->attributes->set('_activity_403_logged', true);
            $user = $request->user();
            $path = ltrim($request->path(), '/');
            $routeName = $request->route()?->getName();
            $moduleKey = self::inferModuleKey($routeName, $path);

            $description = $message
                ? "403 Access Denied: {$message}"
                : "403 Access Denied on /{$path}";

            self::persist($request, $user, 'security_403', $moduleKey, 403, $description);
        } catch (\Throwable) {
            // Fail silently
        }
    }

    /**
     * Persist an activity log row into sys_app_activity_logs.
     */
    protected static function persist(
        Request $request,
        ?User $user,
        string $eventType,
        ?string $moduleKey,
        int $statusCode,
        string $description
    ): void {
        $ip = self::resolveClientIp($request);
        $location = self::resolveLocation($ip, $request);
        $ua = (string) ($request->userAgent() ?? '');
        $parsedUa = self::parseUserAgent($ua);

        $metadata = [
            'query' => self::sanitizeArray($request->query()),
            'referer' => $request->headers->get('referer'),
            'is_inertia' => (bool) $request->header('X-Inertia'),
            'is_ajax' => $request->ajax(),
        ];

        if (in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $input = self::sanitizeArray($request->except(self::SENSITIVE_KEYS));
            if (!empty($input)) {
                $metadata['payload_keys'] = array_keys($input);
                $metadata['payload'] = array_slice($input, 0, 15, true);
            }
        }

        DB::table('sys_app_activity_logs')->insert([
            'fk_employee_id' => $user?->pk_employee_id,
            'employee_name' => $user?->full_name ?? 'Guest',
            'email_address' => $user?->email_address,
            'role_name' => $user?->role_name,
            'event_type' => $eventType,
            'module_key' => $moduleKey,
            'http_method' => strtoupper($request->method()),
            'route_name' => $request->route()?->getName(),
            'url' => mb_substr($request->fullUrl(), 0, 1000),
            'status_code' => $statusCode,
            'ip_address' => $ip,
            'location' => $location,
            'user_agent' => mb_substr($ua, 0, 500),
            'browser' => $parsedUa['browser'],
            'platform' => $parsedUa['platform'],
            'device_type' => $parsedUa['device_type'],
            'description' => $description,
            'metadata' => json_encode($metadata),
            'created_at' => now(),
        ]);
    }

    /**
     * Resolve client IP address.
     */
    public static function resolveClientIp(Request $request): string
    {
        $forwarded = $request->headers->get('X-Forwarded-For');
        if ($forwarded) {
            $parts = array_map('trim', explode(',', $forwarded));
            if (!empty($parts[0]) && filter_var($parts[0], FILTER_VALIDATE_IP)) {
                return $parts[0];
            }
        }

        return $request->ip() ?? '127.0.0.1';
    }

    /**
     * Resolve human-readable location from headers or IP (cached, non-blocking).
     */
    public static function resolveLocation(string $ip, Request $request): string
    {
        // 1. Check CDN / Proxy Geo Headers
        $city = $request->headers->get('CF-IPCity') ?: $request->headers->get('X-Geo-City');
        $country = $request->headers->get('CF-IPCountry') ?: $request->headers->get('X-Geo-Country');
        if ($city && $country) {
            return "{$city}, {$country}";
        }
        if ($country && $country !== 'XX') {
            return "Country: {$country}";
        }

        // 2. Localhost / Loopback
        if (in_array($ip, ['127.0.0.1', '::1', 'localhost'], true)) {
            return 'Localhost (Loopback)';
        }

        // 3. Private LAN ranges
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return 'Internal Network (LAN)';
        }

        // 4. Cached Public IP Geolocation (fast 1s timeout, safe offline fallback)
        return Cache::remember("geo_ip_{$ip}", 86400, function () use ($ip) {
            try {
                $res = Http::timeout(1)->get("http://ip-api.com/json/{$ip}?fields=status,country,regionName,city");
                if ($res->successful()) {
                    $data = $res->json();
                    if (($data['status'] ?? '') === 'success') {
                        $parts = array_filter([
                            $data['city'] ?? null,
                            $data['regionName'] ?? null,
                            $data['country'] ?? null,
                        ]);
                        if (!empty($parts)) {
                            return implode(', ', $parts);
                        }
                    }
                }
            } catch (\Throwable) {
                // Offline or timeout
            }

            return 'External Network';
        });
    }

    /**
     * Parse User-Agent into browser, platform, and device_type.
     *
     * @return array{browser: string, platform: string, device_type: string}
     */
    public static function parseUserAgent(string $ua): array
    {
        if ($ua === '') {
            return ['browser' => 'Unknown', 'platform' => 'Unknown', 'device_type' => 'Unknown'];
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') || str_contains($ua, 'Edge/') => 'Microsoft Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Chrome/') && !str_contains($ua, 'Chromium') => 'Google Chrome',
            str_contains($ua, 'Firefox/') => 'Mozilla Firefox',
            str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome/') => 'Safari',
            str_contains($ua, 'PostmanRuntime') => 'Postman',
            str_contains($ua, 'curl/') => 'cURL',
            default => 'Other Browser',
        };

        $platform = match (true) {
            str_contains($ua, 'Windows NT 10.0') || str_contains($ua, 'Windows NT 11.0') => 'Windows 10/11',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        $deviceType = match (true) {
            str_contains($ua, 'iPad') || str_contains($ua, 'Tablet') => 'Tablet',
            str_contains($ua, 'Mobile') || str_contains($ua, 'Android') || str_contains($ua, 'iPhone') => 'Mobile',
            default => 'Desktop',
        };

        return [
            'browser' => $browser,
            'platform' => $platform,
            'device_type' => $deviceType,
        ];
    }

    /**
     * Infer module key from route name or path.
     */
    protected static function inferModuleKey(?string $routeName, string $path): ?string
    {
        if ($routeName) {
            $prefix = explode('.', $routeName)[0] ?? '';
            if ($prefix !== '') {
                return $prefix;
            }
        }

        $firstSegment = explode('/', trim($path, '/'))[0] ?? '';
        return $firstSegment !== '' ? $firstSegment : 'home';
    }

    /**
     * Build a concise, human-readable description.
     */
    protected static function buildDescription(string $eventType, string $method, ?string $routeName, string $path, int $status): string
    {
        $target = $routeName ?: ('/' . ltrim($path, '/'));

        return match ($eventType) {
            'security_403' => "Blocked (403) attempting {$method} {$target}",
            'auth' => "Authentication event ({$method} {$target})",
            'action' => "Executed {$method} action on {$target} (HTTP {$status})",
            default => "Viewed {$target}",
        };
    }

    /**
     * Recursively sanitize sensitive keys from arrays.
     */
    protected static function sanitizeArray(array $data): array
    {
        $clean = [];
        foreach ($data as $k => $v) {
            if (in_array(strtolower((string) $k), self::SENSITIVE_KEYS, true)) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::sanitizeArray($v);
            } elseif (is_string($v) && mb_strlen($v) > 200) {
                $clean[$k] = mb_substr($v, 0, 200) . '...';
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }
}
