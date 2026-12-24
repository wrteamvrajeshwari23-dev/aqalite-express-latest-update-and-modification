<?php

namespace App\Services;

use App\Helpers\MediaStorage;
use App\Models\Product;
use App\Models\ProductImages;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a whole product: every variant (with its attribute links), every product and variant image row, the
 * product's cart lines and favourites, then the product (translations, tags and add-on links go by foreign key).
 * Rows go in one transaction; the image files are removed afterwards from this server and the external bucket,
 * together with any Media library record that points at the same file. Order lines are kept: they store their
 * own name and price.
 */
class ProductDeletionService
{
    /**
     * @param bool $deferFiles true: delete the rows only and return the candidate files; the caller deletes them after its own
     *                         transaction commits (see deleteUnreferencedFiles), so a rollback never loses a file
     * @return string[] files that were deleted (or, with $deferFiles, the candidates)
     */
    public static function deleteCompletely(Product $product, bool $deferFiles = false): array
    {
        $files = [];
        DB::transaction(function () use ($product, &$files) {
            foreach (ProductVariant::where('product_id', $product->id)->get() as $variant) {
                $variant->attributeValues()->detach();
                $variant->delete();
            }
            $files = ProductImages::where('product_id', $product->id)->pluck('image')->all();
            ProductImages::where('product_id', $product->id)->delete();
            if ($product->image) {
                $files[] = $product->image;
            }
            DB::table('carts')->where('product_id', $product->id)->delete();
            DB::table('favorites')->where('product_id', $product->id)->delete();
            // Product videos (and their posters) go with the product; reels just lose the product from their list.
            if (\Illuminate\Support\Facades\Schema::hasTable('product_videos')) {
                foreach (DB::table('product_videos')->where('product_id', $product->id)->get(['video', 'thumbnail']) as $v) {
                    $files[] = $v->video;
                    $files[] = $v->thumbnail;
                }
                DB::table('product_videos')->where('product_id', $product->id)->delete();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('reel_products')) {
                DB::table('reel_products')->where('product_id', $product->id)->delete();
            }
            $product->delete();
        });

        $files = array_values(array_unique(array_filter($files)));
        if ($deferFiles) {
            return $files;
        }
        // Files another record still names stay (a bulk sheet or a shared upload can point two records at one file).
        $stay = self::referencedFiles($files, (int) $product->id);
        $files = array_values(array_filter($files, fn ($file) => !in_array(trim((string) $file), $stay, true)));
        self::deleteFiles($files);
        return $files;
    }

    /** After the rows are gone: delete the candidate files that no other record still names. */
    public static function deleteUnreferencedFiles(array $files): void
    {
        $files = array_values(array_unique(array_filter($files)));
        $stay = self::referencedFiles($files, 0);
        self::deleteFiles(array_values(array_filter($files, fn ($file) => !in_array(trim((string) $file), $stay, true))));
    }

    /** Delete files from this server and the bucket, and Media library records that point at them. */
    public static function deleteFiles(array $files): void
    {
        $files = array_values(array_unique(array_filter($files)));
        if (!$files) {
            return;
        }
        foreach ($files as $file) {
            DB::table('media')->where(function ($q) use ($file) {
                $q->whereRaw('CONCAT(sub_directory, name) = ?', [$file])
                  ->orWhereRaw("CONCAT(sub_directory, '/', name) = ?", [$file]);
            })->delete();
        }
        MediaStorage::delete($files);
    }

    /**
     * True when a record other than this product's own still names the file. Every table with a file-bearing column is
     * checked (found from the schema, so sliders, offers, blogs, rating images, rider and seller documents, custom-field
     * values and settings are covered), and so is the Media library: a file in the library belongs to the library.
     * Without this, a path named in a product's image rows made deleting that product remove somebody else's file.
     * $productId is the product being deleted (its own rows are skipped); pass 0 when no product owns the file.
     */
    public static function fileStillReferenced(string $file, int $productId): bool
    {
        if (trim($file) === '') {
            return true; // nothing to delete
        }
        return in_array(trim($file), self::referencedFiles([$file], $productId), true);
    }

    /**
     * Of $files, the ones some other record (or the Media library) still names, found with ONE query per file column for
     * the whole list (a category delete asks about thousands of files; a query per file and column timed out).
     *
     * @param  string[]  $files
     * @return string[]  the entries of $files (trimmed) that must stay
     */
    public static function referencedFiles(array $files, int $productId): array
    {
        $files = array_values(array_unique(array_filter(array_map(fn ($f) => trim((string) $f), $files))));
        if (!$files) {
            return [];
        }
        // Every spelling of each path -> the file it stands for.
        $spellings = [];
        foreach ($files as $file) {
            foreach (array_unique([$file, ltrim($file, '/'), preg_replace('#^/?storage/#', '', $file)]) as $v) {
                $spellings[$v] = $file;
            }
        }
        $names = array_keys($spellings);
        $stay = [];

        foreach (array_chunk($names, 500) as $chunk) {
            try {
                $marks = implode(',', array_fill(0, count($chunk), '?'));
                $rows = DB::table('media')
                    ->whereRaw("CONCAT(sub_directory, name) IN ($marks) OR CONCAT(sub_directory, '/', name) IN ($marks)", array_merge($chunk, $chunk))
                    ->selectRaw("CONCAT(sub_directory, name) as a, CONCAT(sub_directory, '/', name) as b")->get();
                foreach ($rows as $row) {
                    foreach ([$row->a, $row->b] as $hit) {
                        if (isset($spellings[$hit])) {
                            $stay[$spellings[$hit]] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // no media table: nothing to protect there
            }

            foreach (self::fileColumns() as $table => $columns) {
                foreach ($columns as $column) {
                    try {
                        $q = DB::table($table)->whereIn($column, $chunk);
                        if ($productId > 0) {
                            if ($table === 'products') {
                                $q->where('id', '!=', $productId);
                            } elseif (in_array($table, ['product_images', 'product_variants'], true)) {
                                $q->where('product_id', '!=', $productId);
                            }
                        }
                        foreach ($q->distinct()->pluck($column) as $hit) {
                            if (isset($spellings[$hit])) {
                                $stay[$spellings[$hit]] = true;
                            }
                        }
                    } catch (\Throwable $e) {
                        // a table we cannot read must not block a delete
                    }
                }
            }
        }
        return array_keys($stay);
    }

    /** @return array<string, string[]> table => columns that can hold a stored file path (cached per request) */
    private static function fileColumns(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [];
        $pattern = '/(image|img|logo|photo|picture|icon|banner|avatar|profile|favicon|background|proof|licen[sc]e|identity|national|document|attachment|^file|_file|^path$|_path$|^value$)/i';
        try {
            $database = DB::getDatabaseName();
            $rows = DB::select(
                "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND DATA_TYPE IN ('varchar','text','tinytext','mediumtext','longtext','char')",
                [$database]
            );
            foreach ($rows as $row) {
                if ($row->t === 'media' || $row->t === 'migrations' || !preg_match($pattern, $row->c)) {
                    continue;
                }
                $map[$row->t][] = $row->c;
            }
        } catch (\Throwable $e) {
            // Without the schema fall back to the tables the old check knew.
            $map = [
                'products' => ['image'], 'product_images' => ['image'], 'product_variants' => ['image'],
                'sellers' => ['logo', 'national_identity_card', 'address_proof'], 'categories' => ['image'],
                'brands' => ['image'], 'users' => ['profile'], 'order_items' => ['image'], 'settings' => ['value'],
            ];
        }
        return $map;
    }
}
