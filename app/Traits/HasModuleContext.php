<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

trait HasModuleContext
{
    /**
     * Boot the trait to automatically register creating hooks and global scopes.
     */
    public static function bootHasModuleContext()
    {
        static::creating(function ($model) {
            $table = $model->getTable();
            if (static::tableHasModuleColumn($table) && empty($model->module_id)) {
                $model->module_id = static::getCurrentModuleId();
            }
        });

        static::addGlobalScope('module', function (Builder $builder) {
            $moduleId = static::getCurrentModuleId();
            if ($moduleId) {
                $table = $builder->getModel()->getTable();
                
                // Static cache to avoid redundant schema calls in the same request
                static $hasModuleId = [];
                if (!isset($hasModuleId[$table])) {
                    $hasModuleId[$table] = static::tableHasModuleColumn($table);
                }

                if ($hasModuleId[$table]) {
                    $from = $builder->getQuery()->from;
                    if (is_string($from)) {
                        $parts = preg_split('/\s+as\s+/i', $from);
                        if (count($parts) > 1) {
                            $table = trim($parts[1]);
                        } else {
                            $parts = preg_split('/\s+/', $from);
                            if (count($parts) > 1) {
                                $table = trim($parts[1]);
                            }
                        }
                    }
                    if ($table === 'custom_fields') {
                        $builder->where(function ($q) use ($table, $moduleId) {
                            $q->where($table . '.module_id', $moduleId)
                              ->orWhereIn($table . '.module', ['customer', 'delivery_boy']);
                        });
                    } else {
                        $builder->where($table . '.module_id', $moduleId);
                    }
                }
            }
        });
    }

    /**
     * Whether $table has a module_id column. Schema::hasColumn() reads information_schema, which is slow on
     * shared MySQL hosts (it ran on every API request, for every module-scoped model). The answer only changes
     * with a migration, so remember it: a "yes" for a day, a "no" briefly so a fresh migration is picked up fast.
     * `php artisan cache:clear` / `optimize:clear` resets it.
     */
    protected static function tableHasModuleColumn(string $table): bool
    {
        // Artisan (migrate / migrate:fresh) changes the schema under us, so never trust the cache there.
        if (app()->runningInConsole()) {
            return Schema::hasColumn($table, 'module_id');
        }

        // Keyed by database too, so a cache shared with another database (or a fresh migrate) is not trusted.
        $key = 'schema:has_module_id:' . Schema::getConnection()->getDatabaseName() . ':' . $table;
        $cached = Cache::get($key);
        if ($cached !== null) {
            return (bool) $cached;
        }

        $has = Schema::hasColumn($table, 'module_id');
        Cache::put($key, $has ? 1 : 0, $has ? 86400 : 600);

        return $has;
    }

    /**
     * Retrieve the current module ID from the request context.
     * Defaults to 1 (Grocery module).
     */
    public static function getCurrentModuleId()
    {
        // Queued job started by a delivery boy (see AppServiceProvider: Queue::before).
        if (app()->bound('module_context_all')) {
            return null;
        }

        // Delivery Boy (role_id = 4) is system/city-wide and not constrained by a single module
        if (auth()->check() && auth()->user()->role_id == 4) {
            return null;
        }

        // 1. Check for a request header first (best for SPA admin panel requests)
        if (request()->hasHeader('X-Module-Id')) {
            return (int) request()->header('X-Module-Id');
        }

        // 2. Check for query parameter/request input
        if (request()->has('module_id')) {
            return (int) request()->input('module_id');
        }

        // 3. Fallback to default (Grocery module = 1)
        return 1;
    }
}
