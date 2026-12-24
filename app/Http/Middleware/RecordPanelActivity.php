<?php

namespace App\Http\Middleware;

use App\Support\ActivityRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Activity log of the panels (alias panel.audit): wraps panel.guard, so it sees the final answer after the write
 * transaction was committed or rolled back. See App\Support\ActivityRecorder.
 */
class RecordPanelActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }
        ActivityRecorder::start();
        $response = null;
        try {
            $response = $next($request);
        } finally {
            ActivityRecorder::finish($request, $response);
        }
        return $response;
    }
}
