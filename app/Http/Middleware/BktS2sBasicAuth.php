<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class BktS2sBasicAuth
{
    private const JSON_OPTIONS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function handle(Request $request, Closure $next): Response
    {
        $allowedIps = config('bkt_s2s.allowed_ips', []);

        if (!empty($allowedIps) && !in_array($request->ip(), $allowedIps, true)) {
            return $this->unauthorized($request, 'ip_not_allowed', [
                'allowed_ips_configured' => count($allowedIps),
            ]);
        }

        $expectedUsername = (string) config('bkt_s2s.username');
        $expectedPassword = (string) config('bkt_s2s.password');

        if ($expectedUsername === '' || $expectedPassword === '') {
            return $this->unauthorized($request, 'credentials_not_configured');
        }

        $username = (string) $request->getUser();
        $password = (string) $request->getPassword();

        if (
            !hash_equals($expectedUsername, $username)
            || !hash_equals($expectedPassword, $password)
        ) {
            return $this->unauthorized($request, 'invalid_basic_auth', [
                'username_present' => $username !== '',
            ]);
        }

        return $next($request);
    }

    private function unauthorized(Request $request, string $reason, array $context = []): Response
    {
        Log::channel('bkt')->warning('BKT S2S unauthorized request', array_merge([
            'reason' => $reason,
            'ip' => $request->ip(),
            'method' => $request->method(),
            'path' => $request->path(),
            'user_agent' => Str::limit((string) $request->userAgent(), 200, ''),
        ], $context));

        return response()->json([
            'status' => 'error',
            'error' => [
                'code' => 'UNAUTHORIZED',
                'message' => 'Unauthorized.',
                'details' => [],
            ],
        ], 401, ['WWW-Authenticate' => 'Basic realm="BKT S2S API"'], self::JSON_OPTIONS);
    }
}
