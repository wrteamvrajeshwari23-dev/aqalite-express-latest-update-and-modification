<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Extracts an uploaded add-on zip without trusting it: entry count, total size and compression ratio are capped,
 * names may not escape the target (absolute, "..", backslashes, control characters, drive letters), symlinks are
 * refused, PHP is accepted only under the allowed top folders (after one optional wrapper folder), and files that
 * could change the server (.env, composer.*, .htaccess, vendor, .git, phar/sh/exe ...) are refused.
 */
class SafeZip
{
    private const BLOCKED_NAMES = ['.env', 'composer.json', 'composer.lock', '.htaccess', '.git', 'vendor', '.user.ini', 'php.ini'];
    private const BLOCKED_EXT = ['phar', 'so', 'sh', 'exe', 'bat', 'cmd', 'phtml', 'php3', 'php4', 'php5', 'php7', 'pht', 'phps'];

    /** @throws RuntimeException with a translation key */
    public static function extract(string $zipFile, string $target, array $options = []): void
    {
        $maxEntries = (int) ($options['max_entries'] ?? 2000);
        $maxTotal = (int) ($options['max_total_bytes'] ?? 200 * 1024 * 1024);
        $maxRatio = (int) ($options['max_ratio'] ?? 200);
        $phpDirs = (array) ($options['php_dirs'] ?? ['app']);

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('plugin_zip_could_not_be_opened');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > $maxEntries) {
                throw new RuntimeException('plugin_zip_has_too_many_files');
            }
            $names = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string) ($stat['name'] ?? '');
                if (str_starts_with($name, '__MACOSX/') || basename($name) === '.DS_Store') {
                    continue;
                }
                self::checkName($name);
                // Unix mode in the high bits of the external attributes: 0120000 = symlink.
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX
                    && ((($attr >> 16) & 0170000) === 0120000)) {
                    throw new RuntimeException('plugin_zip_has_a_link');
                }
                $size = (int) ($stat['size'] ?? 0);
                $packed = max(1, (int) ($stat['comp_size'] ?? 0));
                if ($size > 1024 * 1024 && $size / $packed > $maxRatio) {
                    throw new RuntimeException('plugin_zip_is_not_safe');
                }
                $total += $size;
                if ($total > $maxTotal) {
                    throw new RuntimeException('plugin_zip_is_too_large');
                }
                $names[$i] = $name;
            }

            $wrapper = self::wrapper(array_values($names));
            foreach ($names as $name) {
                $inner = $wrapper !== null && str_starts_with($name, $wrapper . '/') ? substr($name, strlen($wrapper) + 1) : $name;
                $segments = array_values(array_filter(explode('/', $inner), 'strlen'));
                foreach ($segments as $segment) {
                    if (in_array(strtolower($segment), self::BLOCKED_NAMES, true)) {
                        throw new RuntimeException('plugin_zip_has_a_blocked_file');
                    }
                }
                $ext = strtolower(pathinfo($inner, PATHINFO_EXTENSION));
                if (in_array($ext, self::BLOCKED_EXT, true)) {
                    throw new RuntimeException('plugin_zip_has_a_blocked_file');
                }
                if ($ext === 'php' && !in_array($segments[0] ?? '', $phpDirs, true)) {
                    throw new RuntimeException('plugin_zip_has_php_outside_app');
                }
            }

            if (!is_dir($target) && !mkdir($target, 0775, true)) {
                throw new RuntimeException('plugin_folder_could_not_be_written');
            }
            $root = realpath($target);
            foreach ($names as $i => $name) {
                $dest = $root . '/' . $name;
                if (str_ends_with($name, '/')) {
                    if (!is_dir($dest)) {
                        mkdir($dest, 0775, true);
                    }
                    continue;
                }
                $dir = dirname($dest);
                if (!is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                $real = realpath($dir);
                if ($real === false || ($real !== $root && !str_starts_with($real . '/', $root . '/'))) {
                    throw new RuntimeException('plugin_zip_is_not_safe');
                }
                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new RuntimeException('plugin_zip_could_not_be_opened');
                }
                $out = fopen($dest, 'wb');
                stream_copy_to_stream($stream, $out);
                fclose($out);
                fclose($stream);
                @chmod($dest, 0664);
            }
        } finally {
            $zip->close();
        }
    }

    /** Reads one file of the zip (root or inside a single wrapper folder) without extracting. */
    public static function peek(string $zipFile, string $file): ?string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            return null;
        }
        try {
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (!str_starts_with($name, '__MACOSX/')) {
                    $names[] = $name;
                }
            }
            $wrapper = self::wrapper($names);
            $path = ($wrapper !== null ? $wrapper . '/' : '') . $file;
            if (!in_array($path, $names, true)) {
                return null;
            }
            $content = $zip->getFromName($path);
            return $content === false || strlen($content) > 1024 * 1024 ? null : $content;
        } finally {
            $zip->close();
        }
    }

    /** The single top folder every entry sits in (a zipped folder), or null when files are at the root. */
    public static function wrapper(array $names): ?string
    {
        $tops = [];
        foreach ($names as $name) {
            if (basename($name) === '.DS_Store') {
                continue;
            }
            $parts = explode('/', $name, 2);
            if (count($parts) < 2) {
                return null; // a file at the root
            }
            $tops[$parts[0]] = true;
        }
        return count($tops) === 1 ? (string) array_key_first($tops) : null;
    }

    private static function checkName(string $name): void
    {
        if ($name === '' || str_starts_with($name, '/') || str_contains($name, '\\') || preg_match('/[\x00-\x1F\x7F]/', $name)
            || preg_match('/^[A-Za-z]:/', $name) || in_array('..', explode('/', $name), true) || strlen($name) > 255) {
            throw new RuntimeException('plugin_zip_is_not_safe');
        }
    }
}
