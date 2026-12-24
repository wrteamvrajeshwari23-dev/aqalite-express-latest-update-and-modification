<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        // Outermost: sees the final answer. Ends write requests for the browser before after-response work runs.
        \App\Http\Middleware\FinishResponseEarly::class,
        \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \App\Http\Middleware\PanelTokenCookie::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\BlockScriptUploads::class,
        \App\Http\Middleware\ClampPaging::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \App\Http\Middleware\SetLang::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        'api' => [
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            // Demo mode: mask customers' names, emails and phone numbers in panel responses.
            \App\Http\Middleware\MaskCustomerDataInDemo::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array<string, class-string|string>
     */
    protected $middlewareAliases = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'auth.customer' => \App\Http\Middleware\CustomerUserProvider::class,
        'lang' => \App\Http\Middleware\SetLang::class,
        'resolve.language' => \App\Http\Middleware\ResolveLanguage::class,
        'panel.access' => \App\Http\Middleware\EnsurePanelAccess::class,
        // Every panel write: validation by field name + config/panel_validation.php, transaction, no SQL in answers.
        'panel.guard' => \App\Http\Middleware\PanelWriteGuard::class,
        // Activity log of panel creates / edits / deletes (App\Support\ActivityRecorder); wraps panel.guard.
        'panel.audit' => \App\Http\Middleware\RecordPanelActivity::class,
        'customer.active' => \App\Http\Middleware\ActiveCustomerOnly::class,
        'panel.permission' => \App\Http\Middleware\EnforcePanelPermissions::class,
        'permission.any' => \App\Http\Middleware\RequireAnyPermission::class,
        'staff.manager' => \App\Http\Middleware\StaffManagerOnly::class,
        'demo.readonly' => \App\Http\Middleware\BlockWritesInDemoMode::class,
    ];
}
