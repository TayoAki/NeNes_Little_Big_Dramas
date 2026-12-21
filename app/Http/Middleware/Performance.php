<?php

namespace App\Http\Middleware;

use Illuminate\Support\Facades\Log;

class Performance
{
    public function handle($r, $next)
    {
        $start = hrtime(true);
        $response = $next($r);
        $ms = round((hrtime(true) - $start) / 1e6, 1);
        $code = $response->getStatusCode();
        if ($ms >= 750 || $code >= 500 || $code === 429) {
            Log::warning('viewer.performance', ['route' => $r->route()?->uri(), 'ms' => $ms, 'status' => $code, 'peak_bytes' => memory_get_peak_usage(true)]);
        }

        return $response;
    }
}
