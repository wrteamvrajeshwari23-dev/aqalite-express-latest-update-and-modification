<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * EM-116 / EM-122 / EM-131: list endpoints read `limit`, `per_page`, `offset` and `page` straight from the request, so a
 * caller could ask for millions of rows (or a negative offset) in one call. One rule for all of them: a number only, never
 * negative, and capped (customer routes 1000 rows, panel routes 5000). A missing value is left alone, so each endpoint
 * keeps its own default.
 */
class ClampPaging
{
    public function handle(Request $request, Closure $next)
    {
        $max = $request->is('customer/*', 'api/customer/*') ? 1000 : 5000;
        $fix = [];
        foreach (['limit', 'per_page', 'perPage', 'item_per_page'] as $key) {
            if ($request->has($key) && $request->input($key) !== null && is_scalar($request->input($key))) {
                $value = $request->input($key);
                $fix[$key] = is_numeric($value) ? max(0, min((int) $value, $max)) : 0;
            }
        }
        foreach (['offset', 'page', 'item_page'] as $key) {
            if ($request->has($key) && $request->input($key) !== null && is_scalar($request->input($key))) {
                $value = $request->input($key);
                $fix[$key] = is_numeric($value) ? max(0, min((int) $value, 10000000)) : 0;
            }
        }
        if ($fix) {
            $request->merge($fix);
        }
        return $next($request);
    }
}
