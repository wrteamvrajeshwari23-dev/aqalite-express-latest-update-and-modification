<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Is a stored file still referenced anywhere? Scans every text-like column in the database (text, json, long
 * varchar) for the path, skipping the rows being deleted. Used before deleting media that can be shared
 * (copied layouts, images pasted into several texts...).
 */
class MediaUsageService
{
    /**
     * @param array $files   stored relative paths
     * @param array $exclude [table => [column, [ids]]] rows being deleted, not counted as a use
     * @return array the files that are still used elsewhere
     */
    public static function stillUsed(array $files, array $exclude = []): array
    {
        $files = array_values(array_unique(array_filter($files)));
        if (!$files) {
            return [];
        }
        $columns = DB::select("SELECT table_name AS t, column_name AS c FROM information_schema.columns
            WHERE table_schema = DATABASE() AND (data_type IN ('text','mediumtext','longtext','json')
            OR (data_type = 'varchar' AND character_maximum_length >= 100))");
        $used = [];
        foreach ($files as $file) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $file) . '%';
            // JSON columns store "/" as "\/" when written by json_encode without UNESCAPED_SLASHES.
            $likeEsc = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], str_replace('/', '\\/', $file)) . '%';
            foreach ($columns as $col) {
                if ($col->t === 'media') {
                    continue; // the Media library row is removed with the file
                }
                $q = DB::table($col->t)->where(function ($w) use ($col, $like, $likeEsc) {
                    $w->where($col->c, 'like', $like)->orWhere($col->c, 'like', $likeEsc);
                });
                if (isset($exclude[$col->t])) {
                    [$idCol, $ids] = $exclude[$col->t];
                    $q->whereNotIn($idCol, $ids);
                }
                if ($q->exists()) {
                    $used[] = $file;
                    break;
                }
            }
        }
        return $used;
    }

    /** Relative paths under the given folders found anywhere in a string (e.g. builder JSON). */
    public static function pathsIn(string $text, array $folders): array
    {
        $text = str_replace('\\/', '/', $text);
        $alt = implode('|', array_map(fn ($f) => preg_quote(trim($f, '/'), '#'), $folders));
        preg_match_all('#(?:^|[^\w/])((?:' . $alt . ')/[\w.\-/%]+\.[A-Za-z0-9]{2,5})#', $text, $m);
        return array_values(array_unique(array_filter($m[1], fn ($p) => !str_contains($p, '..'))));
    }

    /**
     * A stored file was replaced (or removed from a record): delete the old one from this server, external storage
     * and the Media library - unless it is empty, unchanged, a URL or bundled default (images/...), a Media library
     * file (the library owns it), or still referenced anywhere. Call after the record is saved with its new value.
     * Never throws: a failed cleanup must not fail the save.
     */
    public static function deleteReplaced($old, $new = null): void
    {
        try {
            foreach ((array) $old as $path) {
                if (!is_string($path)) {
                    continue;
                }
                $path = ltrim(trim($path), '/');
                $newPaths = array_map(fn ($n) => is_string($n) ? ltrim(trim($n), '/') : $n, (array) $new);
                if ($path === '' || in_array($path, $newPaths, true) || in_array(strtolower($path), ['null', 'undefined'], true)
                    || preg_match('#^(https?://|images/|assets/)#i', $path) || str_contains($path, '..')) {
                    continue;
                }
                $dir = str_contains($path, '/') ? substr($path, 0, strrpos($path, '/') + 1) : '';
                $name = substr($path, strlen($dir));
                $inLibrary = DB::table('media')->where('name', $name)
                    ->whereIn('sub_directory', [$dir, rtrim($dir, '/')])->exists();
                if ($inLibrary || self::stillUsed([$path])) {
                    continue;
                }
                ProductDeletionService::deleteFiles([$path]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('MediaUsageService: replaced file not cleaned up', ['error' => $e->getMessage()]);
        }
    }

    /** File-type custom field values that changed between the old and new values of a record. */
    public static function deleteReplacedCustomFiles(string $module, $oldValues, $newValues): void
    {
        $old = is_array($oldValues) ? $oldValues : (json_decode((string) $oldValues, true) ?: []);
        $new = is_array($newValues) ? $newValues : (json_decode((string) $newValues, true) ?: []);
        if (!$old) {
            return;
        }
        $fileIds = \App\Models\CustomField::withoutGlobalScope('module')->where('module', $module)->where('type', 'file')
            ->pluck('id')->map(fn ($id) => (string) $id)->all();
        foreach ($old as $id => $value) {
            if (in_array((string) $id, $fileIds, true) && ($new[$id] ?? null) !== $value) {
                self::deleteReplaced($value, $new[$id] ?? null);
            }
        }
    }
}
