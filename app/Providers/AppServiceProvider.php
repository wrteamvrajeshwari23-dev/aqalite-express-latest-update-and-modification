<?php

namespace App\Providers;
use Laravel\Passport\Console\ClientCommand;
use Laravel\Passport\Console\InstallCommand;
use Laravel\Passport\Console\KeysCommand;
use Laravel\Passport\Passport;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Schema\Builder;

use Illuminate\Support\Facades\Validator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Builder::defaultStringLength(191);

        // Activity log (Logs > Admin activity, seller Activity log): model changes of panel writes.
        \App\Support\ActivityRecorder::boot();

        // Per-request memo (App\Support\RequestMemo): empty it after each request (Octane / long-running workers) and
        // whenever a translation, product image, tax rule, category or order is saved or deleted, so nothing stale is ever served.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class, fn () => \App\Support\RequestMemo::flush());
        \Illuminate\Support\Facades\Event::listen(['eloquent.saved: *', 'eloquent.deleted: *'], function (string $event) {
            if (preg_match('/(Translation|ProductImage|TaxRule|TaxRuleComponent|Category|Order)$/', $event)) {
                \App\Support\RequestMemo::flush();
            }
        });

        // Queue worker: report that it is alive (App\Support\Background queues only then) and start every job with fresh
        // settings - Setting::get_value() memoises the settings table, which a long-running worker would otherwise keep.
        \Illuminate\Support\Facades\Queue::looping(function () {
            if (getenv(\App\Support\Background::SPAWNED_ENV)) {
                // One-off worker started by Background: confirm it runs, but it exits when the queue is empty, so it must
                // not count as a permanent worker.
                \Illuminate\Support\Facades\Cache::forget(\App\Support\Background::SPAWN_UNCONFIRMED);
                return;
            }
            \Illuminate\Support\Facades\Cache::put(\App\Support\Background::WORKER_HEARTBEAT, now()->toDateTimeString(), 600);
        });
        // Every queued job carries the module of the request that queued it (X-Module-Id). The worker has no request, so
        // without this every job ran as module 1: orders, items, sellers and settings of other modules were not found.
        \Illuminate\Support\Facades\Queue::createPayloadUsing(function () {
            $all = \App\Models\Order::getCurrentModuleId() === null; // delivery boys: not tied to one module
            return ['module_id' => $all ? null : (int) \App\Models\Order::getCurrentModuleId(), 'module_all' => $all];
        });
        // Runs before the job is unserialised, so its models and relations load in the right module.
        \Illuminate\Support\Facades\Queue::before(function (\Illuminate\Queue\Events\JobProcessing $event) {
            \App\Models\Setting::flushCache();
            \App\Support\RequestMemo::flush();
            \App\Support\Background::$inWorker = true;
            $payload = $event->job->payload();
            if (!empty($payload['module_all'])) {
                app()->instance('module_context_all', true);
            } elseif (!empty($payload['module_id'])) {
                request()->headers->set('X-Module-Id', (string) (int) $payload['module_id']);
            }
        });
        $endJob = function () {
            \App\Support\Background::$inWorker = false;
            request()->headers->remove('X-Module-Id');
            app()->forgetInstance('module_context_all');
        };
        \Illuminate\Support\Facades\Queue::after($endJob);
        \Illuminate\Support\Facades\Queue::failing($endJob);
        \Illuminate\Support\Facades\Queue::exceptionOccurred($endJob);

        // stripe-php turns Stripe's "outdated API version" response header into an E_USER_WARNING, which Laravel
        // rethrows as an exception - that aborted createOrderOnStripe() after Stripe had already accepted the call.
        if (getenv('STRIPE_SUPPRESS_NOTICES') === false) {
            putenv('STRIPE_SUPPRESS_NOTICES=true');
        }

        // The existing OAuth clients have integer IDs (Passport 12); Passport 13 defaults to UUIDs.
        Passport::$clientUuids = false;

        $this->commands([
            InstallCommand::class,
            ClientCommand::class,
            KeysCommand::class,
        ]);

        // Readable field names in validation messages ("translations.4.name" -> "name"): App\Support\ReadableValidator.
        Validator::resolver(function ($translator, $data, $rules, $messages, $attributes) {
            return new \App\Support\ReadableValidator($translator, $data, $rules, $messages, $attributes);
        });

        Validator::extend('validate_packet_images', function ($attribute, $value, $parameters, $validator) {
            $validExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $maxSizeInBytes = 5 * 1024 * 1024; // 5 MB

            foreach ($value as $subArray) {
                if (!is_array($subArray)) {
                    return false; // Sub-array expected
                }

                foreach ($subArray as $file) {
                    if (!$file->isValid()) {
                        return false; // Check if the file is valid
                    }

                    $extension = strtolower((string) $file->guessExtension()); // by content, not the client's file name
                    if (!in_array($extension, $validExtensions)) {
                        return false; // Check if the file extension is valid
                    }

                    if ($file->getSize() > $maxSizeInBytes) {
                        return false; // Check if the file size is within the limit
                    }
                }
            }

            return true;
        });
  




    }
}
