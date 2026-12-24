<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // API calls never get a raw database error or a debug page (SQL, host, stack trace): an uncaught database
        // error becomes {status: 0, message: "<field message>"} (App\Support\DatabaseErrorMessage), whatever APP_DEBUG is.
        $this->renderable(function (\Illuminate\Database\QueryException $e, $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'status' => 0,
                    'message' => \App\Support\DatabaseErrorMessage::friendly($e->getMessage()),
                ])->header('X-Form-Refused', '1'); // HTTP 200 + status 0 like every other panel error
            }
        });

        // Customer API: an uncaught database error is a generic failure, never SQL, a host name or a stack trace.
        $this->renderable(function (\Illuminate\Database\QueryException $e, $request) {
            if ($request->is('customer/*')) {
                \Illuminate\Support\Facades\Log::error('Customer API database error: ' . $e->getMessage());
                \App\Helpers\CommonHelper::resolveResponseLanguage();
                return response()->json(['status' => 0, 'message' => __('something_went_wrong')], 500);
            }
        });

        // Customer API: the route throttle (e.g. throttle:10,1 on customer/login) answers in the same shape as every
        // other customer failure, so the apps can read error_code. HTTP 429 and Retry-After are kept.
        $this->renderable(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, $request) {
            if ($request->is('customer/*')) {
                \App\Helpers\CommonHelper::resolveResponseLanguage();
                return response()->json([
                    'status' => 0,
                    'message' => __('too_many_attempts_try_again_later'),
                    'error_code' => 'too_many_attempts_try_again_later',
                ], 429, $e->getHeaders());
            }
        });
    }
}
