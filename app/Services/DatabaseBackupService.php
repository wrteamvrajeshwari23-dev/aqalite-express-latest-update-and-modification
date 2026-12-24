<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * SQL dump of the panel's MySQL database, written in PHP (no mysqldump needed on shared hosting).
 * Used by the sidebar "Download Database" button (streamed .sql) and by Settings > Database Backup (stored copies).
 *
 * Stored backups live in storage/app/backups (never public), named "backup-YYYY-MM-DD-HHMMSS.sql[.gz]".
 * Only the newest MAX_BACKUPS are kept. File names are always checked against NAME_PATTERN, so a request can never
 * reach a file outside that folder.
 */
class DatabaseBackupService
{
    public const MAX_BACKUPS = 10;
    public const NAME_PATTERN = '/^backup-\d{4}-\d{2}-\d{2}-\d{6}(-\d+)?\.sql(\.gz)?$/';
    private const CHUNK = 1000;

    public function directory(): string
    {
        $dir = storage_path('app/backups');
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        // Keep the folder closed to the web even if storage/ is ever exposed by mistake.
        if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        }
        return $dir;
    }

    /** @return array<int, array{name:string,size:int,created_at:string,timestamp:int}> newest first */
    public function list(): array
    {
        $files = [];
        foreach (glob($this->directory() . '/backup-*') ?: [] as $path) {
            $name = basename($path);
            if (!is_file($path) || !preg_match(self::NAME_PATTERN, $name)) {
                continue;
            }
            $time = (int) filemtime($path);
            $files[] = [
                'name' => $name,
                'size' => (int) filesize($path),
                'created_at' => date('Y-m-d H:i:s', $time),
                'timestamp' => $time,
            ];
        }
        usort($files, fn ($a, $b) => [$b['timestamp'], $b['name']] <=> [$a['timestamp'], $a['name']]);
        return $files;
    }

    /** Absolute path of a stored backup, or null when the name is not a valid backup name or the file is gone. */
    public function pathFor(string $name): ?string
    {
        if ($name !== basename($name) || !preg_match(self::NAME_PATTERN, $name)) {
            return null;
        }
        $path = $this->directory() . DIRECTORY_SEPARATOR . $name;
        return is_file($path) ? $path : null;
    }

    public function delete(string $name): bool
    {
        $path = $this->pathFor($name);
        return $path !== null && @unlink($path);
    }

    /** Write a new stored backup (gzip when zlib is available), drop the oldest beyond MAX_BACKUPS. Returns its entry. */
    public function create(): array
    {
        @set_time_limit(0);
        $gzip = function_exists('gzopen');
        $dir = $this->directory();
        $base = 'backup-' . now()->format('Y-m-d-His');
        $name = $base . ($gzip ? '.sql.gz' : '.sql');
        for ($i = 2; file_exists($dir . '/' . $name); $i++) {
            $name = $base . '-' . $i . ($gzip ? '.sql.gz' : '.sql');
        }
        $path = $dir . '/' . $name;
        $tmp = $path . '.part';

        $handle = $gzip ? @gzopen($tmp, 'wb6') : @fopen($tmp, 'wb');
        if (!$handle) {
            throw new RuntimeException('Could not write to storage/app/backups. Check that the folder is writable.');
        }
        $write = $gzip ? fn (string $s) => gzwrite($handle, $s) : fn (string $s) => fwrite($handle, $s);
        try {
            $this->dump($write);
        } catch (\Throwable $e) {
            $gzip ? gzclose($handle) : fclose($handle);
            @unlink($tmp);
            throw $e;
        }
        $gzip ? gzclose($handle) : fclose($handle);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Could not save the backup file.');
        }
        @chmod($path, 0640);

        $this->prune();

        foreach ($this->list() as $file) {
            if ($file['name'] === $name) {
                return $file;
            }
        }
        return ['name' => $name, 'size' => (int) @filesize($path), 'created_at' => now()->toDateTimeString(), 'timestamp' => time()];
    }

    /** Keep the newest MAX_BACKUPS stored backups. Returns the names deleted. */
    public function prune(): array
    {
        $deleted = [];
        foreach (array_slice($this->list(), self::MAX_BACKUPS) as $old) {
            if ($this->delete($old['name'])) {
                $deleted[] = $old['name'];
            }
        }
        return $deleted;
    }

    /** File name for a one-off download (sidebar button). */
    public function downloadName(): string
    {
        return config('database.connections.' . config('database.default') . '.database', 'database') . '-backup-' . now()->format('Y-m-d-His') . '.sql';
    }

    /**
     * Write the whole database as SQL through $write(string). Tables (structure + data) first, then views.
     * Rows are read in chunks (by primary key when there is a single-column one), so memory stays flat on big tables.
     */
    public function dump(callable $write): void
    {
        @set_time_limit(0);
        $conn = DB::connection();
        $pdo = $conn->getPdo();
        $database = $conn->getDatabaseName();

        $write("-- eMarket database backup\n-- Database: `{$database}`\n-- Created: " . now()->toDateTimeString()
            . "\n-- Server: MySQL " . $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION) . "\n\n"
            . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET time_zone='+00:00';\n\n");

        $tables = [];
        $views = [];
        foreach ($conn->select('SHOW FULL TABLES') as $row) {
            $row = array_values((array) $row);
            if (strtoupper($row[1] ?? '') === 'VIEW') {
                $views[] = $row[0];
            } else {
                $tables[] = $row[0];
            }
        }

        // Session time zone UTC while reading, so TIMESTAMP values match the "SET time_zone" above.
        $oldZone = $conn->selectOne('SELECT @@session.time_zone AS tz')->tz ?? null;
        $conn->statement("SET time_zone='+00:00'");
        try {
            foreach ($tables as $table) {
                $this->dumpTable($table, $write);
            }
        } finally {
            if ($oldZone) {
                $conn->statement('SET time_zone=' . $pdo->quote($oldZone));
            }
        }

        foreach ($views as $view) {
            $create = (array) $conn->selectOne('SHOW CREATE VIEW ' . $this->q($view));
            $sql = $create['Create View'] ?? null;
            if ($sql) {
                // Drop DEFINER so the view imports under any user.
                $sql = preg_replace('/\sDEFINER=`[^`]+`@`[^`]+`/', '', $sql);
                $write("DROP VIEW IF EXISTS {$this->q($view)};\n{$sql};\n\n");
            }
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\n");
    }

    private function dumpTable(string $table, callable $write): void
    {
        $conn = DB::connection();
        $pdo = $conn->getPdo();
        $qt = $this->q($table);

        $create = (array) $conn->selectOne('SHOW CREATE TABLE ' . $qt);
        $write("-- Table {$qt}\nDROP TABLE IF EXISTS {$qt};\n" . ($create['Create Table'] ?? '') . ";\n\n");

        $columns = $conn->select('SHOW COLUMNS FROM ' . $qt);
        $names = [];
        $binary = [];
        $skip = [];
        foreach ($columns as $c) {
            $extra = strtolower((string) ($c->Extra ?? ''));
            // Generated columns cannot be inserted.
            if (str_contains($extra, 'generated')) {
                $skip[$c->Field] = true;
                continue;
            }
            $names[] = $c->Field;
            if (preg_match('/blob|binary|bit\(|geometry|point|polygon|linestring/i', (string) $c->Type)) {
                $binary[$c->Field] = true;
            }
        }
        if (!$names) {
            return;
        }
        $columnList = '(' . implode(', ', array_map(fn ($n) => $this->q($n), $names)) . ')';
        $select = implode(', ', array_map(fn ($n) => isset($binary[$n]) ? 'HEX(' . $this->q($n) . ') AS ' . $this->q($n) : $this->q($n), $names));

        $pk = array_map(fn ($k) => $k->Column_name, $conn->select('SHOW KEYS FROM ' . $qt . " WHERE Key_name = 'PRIMARY'"));
        $singleKey = count($pk) === 1 && !isset($skip[$pk[0]]) ? $pk[0] : null;

        $emit = function (array $rows) use ($write, $qt, $columnList, $names, $binary, $pdo) {
            if (!$rows) {
                return;
            }
            $values = [];
            foreach ($rows as $row) {
                $row = (array) $row;
                $cells = [];
                foreach ($names as $n) {
                    $v = $row[$n] ?? null;
                    if ($v === null) {
                        $cells[] = 'NULL';
                    } elseif (isset($binary[$n])) {
                        $cells[] = $v === '' ? "''" : '0x' . $v;
                    } elseif (is_int($v) || is_float($v)) {
                        $cells[] = (string) $v;
                    } else {
                        $cells[] = $pdo->quote((string) $v);
                    }
                }
                $values[] = '(' . implode(',', $cells) . ')';
            }
            $write("INSERT INTO {$qt} {$columnList} VALUES\n" . implode(",\n", $values) . ";\n");
        };

        if ($singleKey) {
            $qk = $this->q($singleKey);
            $last = null;
            do {
                $sql = "SELECT {$select}" . (in_array($singleKey, $names, true) && !isset($binary[$singleKey]) ? '' : ", {$qk} AS `__k`")
                    . " FROM {$qt}" . ($last !== null ? " WHERE {$qk} > ?" : '') . " ORDER BY {$qk} LIMIT " . self::CHUNK;
                $rows = $conn->select($sql, $last !== null ? [$last] : []);
                $emit($rows);
                if ($rows) {
                    $end = (array) end($rows);
                    $last = $end['__k'] ?? $end[$singleKey];
                }
            } while (count($rows) === self::CHUNK);
        } else {
            $offset = 0;
            $order = $pk ? ' ORDER BY ' . implode(', ', array_map(fn ($n) => $this->q($n), $pk)) : '';
            do {
                $rows = $conn->select("SELECT {$select} FROM {$qt}{$order} LIMIT " . self::CHUNK . " OFFSET {$offset}");
                $emit($rows);
                $offset += self::CHUNK;
            } while (count($rows) === self::CHUNK);
        }
        $write("\n");
    }

    private function q(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
