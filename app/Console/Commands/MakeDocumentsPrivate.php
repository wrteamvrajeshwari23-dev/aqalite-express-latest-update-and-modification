<?php

namespace App\Console\Commands;

use App\Helpers\MediaStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-time move of identity documents that were uploaded before private storage existed.
 *
 * Before: custom-field files of sellers, delivery boys and customers (identity card, licence, address proof ...) and order
 * prescriptions sat on the public disk with names like 1731500000_48213.jpg, open to anyone at /storage/....
 * Now: they go to storage/app/private_documents/ under a random name and are shown only through signed links.
 *
 * Dry run by default; --apply copies the file, updates the database row and then deletes the public copy.
 * Safe to run again: rows that are already private are skipped.
 */
class MakeDocumentsPrivate extends Command
{
    protected $signature = 'documents:make-private {--apply : Move the files (default is a dry run)}';

    protected $description = 'Move identity documents and prescriptions from the public disk to private storage';

    private const MODULE_TABLES = ['seller' => 'sellers', 'delivery_boy' => 'delivery_boys', 'customer' => 'users'];

    private int $moved = 0;
    private int $missing = 0;

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'APPLY mode: files will be moved.' : 'Dry run: nothing is changed. Use --apply to move the files.');

        // 1. Custom-field files of sellers, delivery boys and customers
        foreach (self::MODULE_TABLES as $module => $table) {
            $fileFieldIds = DB::table('custom_fields')->where('module', $module)->where('type', 'file')->pluck('id')->map(fn ($id) => (string) $id)->all();
            if (!$fileFieldIds) {
                continue;
            }
            $rows = DB::table($table)->whereNotNull('custom_field_values')->select('id', 'custom_field_values')->get();
            foreach ($rows as $row) {
                $values = json_decode((string) $row->custom_field_values, true);
                if (!is_array($values)) {
                    continue;
                }
                $changed = false;
                $oldPaths = [];
                foreach ($fileFieldIds as $fieldId) {
                    $path = $values[$fieldId] ?? null;
                    if (!is_string($path) || $path === '' || MediaStorage::isPrivate($path)) {
                        continue;
                    }
                    $new = $this->move($path, $module . 's', $apply);
                    if ($new !== null) {
                        $oldPaths[] = $path;
                        $values[$fieldId] = $new;
                        $changed = true;
                    }
                }
                if ($changed && $apply) {
                    DB::table($table)->where('id', $row->id)->update(['custom_field_values' => json_encode($values)]);
                    MediaStorage::delete($oldPaths); // only after the new path is saved
                }
            }
            $this->line("{$table}: checked {$rows->count()} rows");
        }

        // 2. Order prescriptions
        if (DB::getSchemaBuilder()->hasTable('order_prescriptions')) {
            $rows = DB::table('order_prescriptions')->select('id', 'image')->get();
            foreach ($rows as $row) {
                if (!$row->image || MediaStorage::isPrivate($row->image)) {
                    continue;
                }
                $new = $this->move($row->image, 'orders/prescriptions', $apply);
                if ($new !== null && $apply) {
                    DB::table('order_prescriptions')->where('id', $row->id)->update(['image' => $new]);
                    MediaStorage::delete([$row->image]); // only after the new path is saved
                }
            }
            $this->line("order_prescriptions: checked {$rows->count()} rows");
        }

        $this->info(($apply ? 'Moved' : 'Would move') . " {$this->moved} file(s); {$this->missing} path(s) had no file on disk (left as they are).");
        if (!$apply && $this->moved > 0) {
            $this->warn('Run again with --apply to move them.');
        }
        return self::SUCCESS;
    }

    /** Copy one public file to private storage; returns the new path (or null when there is nothing to move). */
    private function move(string $path, string $folder, bool $apply): ?string
    {
        $path = ltrim($path, '/');
        $source = MediaStorage::local()->exists($path) ? MediaStorage::local() : null;
        if (!$source && MediaStorage::isConfigured()) {
            try {
                $source = MediaStorage::external()->exists($path) ? MediaStorage::external() : null;
            } catch (\Throwable $e) {
                $source = null;
            }
        }
        if (!$source) {
            $this->missing++;
            return null;
        }
        $this->moved++;
        if (!$apply) {
            $this->line("  would move {$path}");
            return $path; // only used to count in a dry run
        }

        $extension = strtolower(preg_replace('/[^a-z0-9]/i', '', pathinfo($path, PATHINFO_EXTENSION))) ?: 'bin';
        $folder = trim(preg_replace('#[^A-Za-z0-9_/-]#', '', $folder), '/');
        $new = MediaStorage::PRIVATE_PREFIX . $folder . '/' . bin2hex(random_bytes(20)) . '.' . $extension;
        $stream = $source->readStream($path);
        MediaStorage::privateDisk()->put($new, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        if (!MediaStorage::privateDisk()->exists($new)) {
            $this->error("  could not copy {$path}, left as it is");
            $this->moved--;
            return null;
        }
        return $new; // the caller saves the new path, then deletes the public copy
    }
}
