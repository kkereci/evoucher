<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;


class CheckPort
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $target = null): Response
    {
        $port = $this->expectedPort($target);

        if ($request->getPort() !== $port) {
            if ($target === 'bkt') {
                Log::channel('bkt')->warning('BKT S2S wrong port request', [
                    'expected_port' => $port,
                    'actual_port' => $request->getPort(),
                    'ip' => $request->ip(),
                    'method' => $request->method(),
                    'path' => $request->path(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 200, ''),
                ]);
            }

            abort(403, sprintf('Unauthorized: This route is only accessible on port %d.', $port));
        }

        return $next($request);
    }

    private function expectedPort(?string $target): int
    {
        return match ($target) {
            'bkt' => (int) config('bkt_s2s.api_port', 7080),
            default => (int) config('credins.admin_port'),
        };
    }
}
