<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureCheckoutOpen
{
    public function handle(Request $request, Closure $next)
    {
        if (config('checkout.paused')) {
            $headers = ['Retry-After' => '300', 'Cache-Control' => 'no-store'];

            if ($request->expectsJson()) {
                return response()->json(['message' => __('checkout.paused_message')], 503, $headers);
            }

            return response()->view('voucher.paused', [], 503, $headers);
        }

        return $next($request);
    }
}
