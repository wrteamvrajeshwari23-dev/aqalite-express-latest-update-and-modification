<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lets the browser finish a write request before the work queued "after the response" runs
 * (order status push / e-mail / SMS, SendEmailJob, App\Support\Background when no queue worker is running).
 *
 * PHP-FPM closes the connection early by itself (fastcgi_finish_request). The PHP built-in server
 * (php artisan serve) and Apache mod_php do not: the browser kept waiting until every e-mail, push and SMS
 * had been sent, so changing an order status took seconds. With an exact Content-Length and
 * "Connection: close" the browser has the whole answer at once; PHP keeps running the after-response work
 * (ignore_user_abort) on the open connection.
 *
 * Only POST / PUT / PATCH / DELETE answers, never file downloads or streams.
 */
class FinishResponseEarly
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (function_exists('fastcgi_finish_request')
            || in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse
            || $response->headers->has('Content-Length')
            || in_array(PHP_SAPI, ['cli', 'phpdbg'], true)
            || filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN)) {   // PHP gzip changes the length
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content)) {
            return $response;
        }

        ignore_user_abort(true);
        $response->headers->set('Content-Length', (string) strlen($content));
        $response->headers->set('Connection', 'close');

        return $response;
    }
}
