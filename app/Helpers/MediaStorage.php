<?php

namespace App\Helpers;

use App\Models\Setting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Single entry point for uploaded media. Local `public` disk stays the default; when the admin
 * switches "External Storage" on (Settings > External Storage) new uploads go to an S3-compatible
 * bucket (AWS S3, Cloudflare R2, DigitalOcean Spaces, MinIO, Wasabi ...) and URLs point at it.
 * DB rows keep storing relative paths, so nothing in the database changes when toggling.
 */
class MediaStorage
{
    private static ?Filesystem $external = null;

    /** Setting keys owned by this feature. The secret is stored encrypted. */
    public const KEYS = [
        'external_storage_enabled',
        'external_storage_provider',
        'external_storage_key',
        'external_storage_secret',
        'external_storage_region',
        'external_storage_bucket',
        'external_storage_endpoint',
        'external_storage_url',
        'external_storage_path_style',
        'external_storage_synced',
    ];

    /** Credentials present, regardless of the on/off toggle (needed to reach files uploaded while it was on). */
    public static function isConfigured(): bool
    {
        return Setting::get_value('external_storage_key') !== ''
            && Setting::get_value('external_storage_secret') !== ''
            && Setting::get_value('external_storage_bucket') !== '';
    }

    /** Toggle is on AND credentials are saved. */
    public static function enabled(): bool
    {
        return (int) Setting::get_value('external_storage_enabled') === 1 && self::isConfigured();
    }

    public static function local(): Filesystem
    {
        return Storage::disk('public');
    }

    public static function decryptedSecret(?string $stored = null): string
    {
        $stored ??= Setting::get_value('external_storage_secret');
        if ($stored === '') {
            return '';
        }
        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function diskConfig(array $override = []): array
    {
        $endpoint = $override['endpoint'] ?? Setting::get_value('external_storage_endpoint');
        $pathStyle = $override['path_style'] ?? Setting::get_value('external_storage_path_style');
        return [
            'driver' => 's3',
            'key' => $override['key'] ?? Setting::get_value('external_storage_key'),
            'secret' => $override['secret'] ?? self::decryptedSecret(),
            'region' => ($override['region'] ?? Setting::get_value('external_storage_region')) ?: 'us-east-1',
            'bucket' => $override['bucket'] ?? Setting::get_value('external_storage_bucket'),
            'url' => $override['url'] ?? (Setting::get_value('external_storage_url') ?: null),
            'endpoint' => $endpoint ?: null,
            'use_path_style_endpoint' => (bool) (int) $pathStyle,
            'throw' => true,
        ];
    }

    /** The bucket disk, built at runtime from the saved settings. */
    public static function external(): Filesystem
    {
        return self::$external ??= Storage::build(self::diskConfig());
    }

    /** Build a throw-away disk from unsaved form values (connection test). */
    public static function buildFrom(array $override): Filesystem
    {
        return Storage::build(self::diskConfig($override));
    }

    public static function forgetCache(): void
    {
        self::$external = null;
    }

    // ---------------------------------------------------------------------------------------------
    // Private documents: identity cards, licences, address proofs, prescriptions.
    // They live OUTSIDE the web root (storage/app/private_documents, never /storage), get a random name that
    // cannot be guessed, and are shown only through a short-lived signed link (route `private.document`) that
    // an authorised API answer hands out. A path that starts with PRIVATE_PREFIX is a private document.
    // ---------------------------------------------------------------------------------------------
    public const PRIVATE_PREFIX = 'private_documents/';

    public static function isPrivate(?string $path): bool
    {
        return is_string($path) && str_starts_with(ltrim($path, '/'), self::PRIVATE_PREFIX);
    }

    /** Disk of the private documents (storage/app, not reachable from the browser). */
    public static function privateDisk(): Filesystem
    {
        return Storage::disk('local');
    }

    /** Store an uploaded document privately; returns the relative path to save in the database. */
    public static function putPrivate(string $folder, \Illuminate\Http\UploadedFile $file): string
    {
        $extension = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $file->guessExtension()));
        $extension = substr($extension, 0, 6) ?: 'bin';
        $folder = trim(preg_replace('#[^A-Za-z0-9_/-]#', '', $folder), '/');
        // 160 random bits: the name cannot be guessed or counted up (the old names were time() + a 5 digit number).
        $name = bin2hex(random_bytes(20)) . '.' . $extension;
        $path = self::PRIVATE_PREFIX . ($folder !== '' ? $folder . '/' : '') . $name;
        self::privateDisk()->putFileAs(dirname($path), $file, basename($path));
        return $path;
    }

    /** A 30 minute link to a private document. Only hand it out inside an answer the caller is allowed to see. */
    public static function privateUrl(string $path, int $minutes = 30): string
    {
        // The link ends in the real extension (".../private-document/<token>.jpg?...") so the panels can tell an image from a PDF.
        $token = rtrim(strtr(base64_encode(ltrim($path, '/')), '+/', '-_'), '=');
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'bin';
        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'private.document',
            now()->addMinutes($minutes),
            ['file' => $token . '.' . $extension]
        );
    }

    /** The relative path inside a signed link, or null when it is not a valid private document path. */
    public static function privatePathFromToken(string $token): ?string
    {
        $path = base64_decode(strtr($token, '-_', '+/'), true);
        if ($path === false || !self::isPrivate($path) || str_contains($path, '..') || !preg_match('#^[A-Za-z0-9_./-]+$#', $path)) {
            return null;
        }
        return $path;
    }

    /** Disk new uploads are written to. */
    public static function disk(): Filesystem
    {
        return self::enabled() ? self::external() : self::local();
    }

    /** Both locations are checked: files can sit on either side of a toggle switch. */
    public static function exists(?string $path): bool
    {
        if (!$path) {
            return false;
        }
        if (self::isPrivate($path)) {
            return self::privateDisk()->exists($path);
        }
        if (self::local()->exists($path)) {
            return true;
        }
        if (self::isConfigured()) {
            try {
                return self::external()->exists($path);
            } catch (\Throwable $e) {
                return false;
            }
        }
        return false;
    }

    /**
     * Delete a stored file wherever it is: on this server and, when a bucket is configured, in the bucket.
     * Both are tried whatever the active option is, because a file stays where it was uploaded: switching
     * between Local and a provider later must not leave the old copies behind.
     */
    public static function delete($paths): void
    {
        $paths = array_values(array_filter((array) $paths));
        if (!$paths) {
            return;
        }
        // Private documents are only ever on the private disk.
        $privatePaths = array_values(array_filter($paths, fn ($p) => self::isPrivate($p)));
        if ($privatePaths) {
            try {
                self::privateDisk()->delete($privatePaths);
            } catch (\Throwable $e) {
                // a missing file is fine
            }
            $paths = array_values(array_diff($paths, $privatePaths));
            if (!$paths) {
                return;
            }
        }
        try {
            self::local()->delete($paths);
        } catch (\Throwable $e) {
            // a missing local file is fine
        }
        if (self::isConfigured()) {
            try {
                self::external()->delete($paths);
            } catch (\Throwable $e) {
                // Bucket unreachable or credentials wrong: the record still goes, so log the leftover file(s).
                \Illuminate\Support\Facades\Log::warning('MediaStorage: could not delete from external storage', [
                    'paths' => $paths,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public static function localUrl(string $path = ''): string
    {
        return asset('storage/' . ltrim($path, '/'));
    }

    public static function externalBaseUrl(): string
    {
        $url = trim((string) Setting::get_value('external_storage_url'));
        if ($url !== '') {
            return rtrim($url, '/');
        }
        $endpoint = rtrim((string) Setting::get_value('external_storage_endpoint'), '/');
        $bucket = Setting::get_value('external_storage_bucket');
        if ($endpoint !== '') {
            return (int) Setting::get_value('external_storage_path_style') === 1
                ? $endpoint . '/' . $bucket
                : preg_replace('#^(https?://)#', '$1' . $bucket . '.', $endpoint);
        }
        $region = Setting::get_value('external_storage_region') ?: 'us-east-1';
        return 'https://' . $bucket . '.s3.' . $region . '.amazonaws.com';
    }

    /** Base used when concatenating URLs in raw SQL (no per-file existence check possible there). */
    public static function baseUrl(): string
    {
        return self::enabled() ? self::externalBaseUrl() : rtrim(self::localUrl(), '/');
    }

    /** Bucket URL back to the stored relative path, or null when the value is not a bucket URL. */
    public static function relativeFromExternalUrl(string $value): ?string
    {
        if (!self::isConfigured()) {
            return null;
        }
        $base = self::externalBaseUrl() . '/';
        return str_starts_with($value, $base) ? substr($value, strlen($base)) : null;
    }

    /**
     * Public URL of a stored relative path.
     * - Toggle on: bucket URL, except files not yet synced that still only exist locally.
     * - Toggle off: local URL, except files that only exist in the bucket (uploaded while it was on).
     */
    public static function url(?string $path): string
    {
        $path = ltrim((string) $path, '/');
        if ($path === '') {
            return '';
        }
        if (self::isPrivate($path)) {
            return self::privateUrl($path); // signed, short-lived: never a plain /storage link
        }
        if (self::enabled()) {
            $synced = (int) Setting::get_value('external_storage_synced') === 1;
            if (!$synced && self::local()->exists($path)) {
                return self::localUrl($path);
            }
            return self::externalBaseUrl() . '/' . $path;
        }
        if (self::isConfigured() && !self::local()->exists($path)) {
            return self::externalBaseUrl() . '/' . $path;
        }
        return self::localUrl($path);
    }
}
