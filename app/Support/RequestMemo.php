<?php

namespace App\Support;

/**
 * Per-request memo for repeated, read-only lookups (a translation row, a product's first image, tax rules).
 * A product list used to fetch the same row dozens of times; this keeps the first answer for the rest of the request.
 *
 * Only used while serving a read-only HTTP request (GET / HEAD, plus the read-only POST calls listed below): never in
 * console commands or queue workers, and never during a write, so a save followed by a read in the same request always sees the new data. It is emptied after every
 * request (Octane-safe) and whenever a translation / product image model is saved or deleted (AppServiceProvider).
 * API output is unchanged: the memo returns exactly what the query returned the first time.
 */
final class RequestMemo
{
    /**
     * Customer API calls that use POST but only read (the apps send their filters in the body). Checked: these
     * controller methods never write. Any other POST / PUT / DELETE request never uses the memo.
     */
    private const READ_ONLY_POST = [
        'customer/products',
        'customer/products/similar',
        'customer/products/rating/image_list',
        'customer/product_by_id',
    ];

    /** @var array<string, array<string, mixed>> bucket => key => value */
    private static array $store = [];

    public static function enabled(): bool
    {
        if (app()->runningInConsole()) {
            return false;
        }
        $request = request();

        if ($request === null) {
            return false;
        }

        return $request->isMethodSafe() || ($request->isMethod('POST') && in_array(trim($request->path(), '/'), self::READ_ONLY_POST, true));
    }

    /** The value for bucket/key, computed by $resolve the first time in this request. */
    public static function remember(string $bucket, $key, callable $resolve)
    {
        if (!self::enabled()) {
            return $resolve();
        }
        $key = (string) $key;
        if (!isset(self::$store[$bucket]) || !array_key_exists($key, self::$store[$bucket])) {
            self::$store[$bucket][$key] = $resolve();
        }

        return self::$store[$bucket][$key];
    }

    /** Store a value fetched in bulk (e.g. one query for a whole product list). */
    public static function put(string $bucket, $key, $value): void
    {
        if (self::enabled()) {
            self::$store[$bucket][(string) $key] = $value;
        }
    }

    public static function has(string $bucket, $key): bool
    {
        return self::enabled() && isset(self::$store[$bucket]) && array_key_exists((string) $key, self::$store[$bucket]);
    }

    /** Forget one bucket, or everything. */
    public static function flush(?string $bucket = null): void
    {
        if ($bucket === null) {
            self::$store = [];
        } else {
            unset(self::$store[$bucket]);
        }
    }
}
