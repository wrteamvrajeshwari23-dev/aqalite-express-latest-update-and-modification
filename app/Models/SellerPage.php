<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A seller's own Page Builder page (seller panel > Store pages): a tree of Home Builder sections that only ever shows
 * that seller's products, categories and brands (HomeLayoutResolver::forSeller). Every seller has one default page
 * (is_default = 1): its store page, opened from the store card / seller redirect. Shown in the app under an app bar
 * (back + title + header icons) and on the website under the site header with a title band.
 */
class SellerPage extends Model
{
    protected $table = 'seller_pages';
    protected $guarded = [];

    protected $casts = [
        'seller_id'      => 'integer',
        'module_id'      => 'integer',
        'title'          => 'array',
        'settings'       => 'array',
        'draft_json'     => 'array',
        'published_json' => 'array',
        'is_active'      => 'boolean',
        'is_default'     => 'boolean',
        'published_at'   => 'datetime',
        // Schedule times: UTC, whatever the runtime timezone (see UtcDateTime).
        'scheduled_publish_at' => \App\Casts\UtcDateTime::class,
        'starts_at'      => \App\Casts\UtcDateTime::class,
        'ends_at'        => \App\Casts\UtcDateTime::class,
        'fallback_page_id' => 'integer',
    ];

    /** Header icons and options (page settings), with their defaults. */
    public const SETTINGS = [
        'show_search'     => true,   // search inside this store
        'show_share'      => true,   // share the page link
        'show_cart'       => true,   // cart with item count
        'show_store_logo' => false,  // store logo before the title
        'show_store_info' => false,  // "i": store details (address, timings, rating)
        'show_reels'      => true,   // the store's reels on the page (apps / website)
    ];

    public function seller()
    {
        return $this->belongsTo(Seller::class);
    }

    /** Pages customers may open: published and switched on. */
    public function scopeServable(Builder $query): Builder
    {
        return $query->where('status', 'published')->where('is_active', 1);
    }

    /* ---------------------------------------------------------------------------------------------
     * Scheduling (same rules as the Home Builder, HomeLayoutResolver::pickLayout): a page with a live
     * window (starts_at / ends_at) is the store page while it is open; when it closes its alternate
     * (fallback_page_id) takes over, else the default store page.
     * ------------------------------------------------------------------------------------------- */

    public function hasWindow(): bool
    {
        return $this->starts_at !== null || $this->ends_at !== null;
    }

    public function isClosed(Carbon $now): bool
    {
        return $this->ends_at !== null && $this->ends_at->lte($now);
    }

    public function hasStarted(Carbon $now): bool
    {
        return $this->starts_at === null || $this->starts_at->lte($now);
    }

    /** Customers may open it now: published, on, and inside its window (when it has one). */
    public function isOpen(?Carbon $now = null): bool
    {
        $now = $now ?: Carbon::now();
        return $this->status === 'published' && $this->is_active && $this->hasStarted($now) && !$this->isClosed($now);
    }

    private static function inWindow(SellerPage $p, Carbon $now): bool
    {
        return $p->hasWindow() && $p->isOpen($now);
    }

    /**
     * The page shown as a store's page at $now, plus why ('window' | 'fallback' | 'default'):
     * a page inside its live window (latest start wins), else the alternate of the most recently closed
     * page (chains followed), else the default store page.
     *
     * @return array{0: ?SellerPage, 1: string}
     */
    public static function pickLive(int $sellerId, ?Carbon $now = null, $pages = null): array
    {
        $now = $now ?: Carbon::now();
        $pages = $pages ?? self::where('seller_id', $sellerId)->get()->keyBy('id');

        $windowed = $pages->filter(fn($p) => self::inWindow($p, $now))
            ->sortByDesc(fn($p) => [$p->starts_at ? $p->starts_at->timestamp : 0, $p->published_at ? $p->published_at->timestamp : 0, $p->id]);
        if ($windowed->isNotEmpty()) {
            return [$windowed->first(), 'window'];
        }

        $closed = $pages->filter(fn($p) => $p->status === 'published' && $p->fallback_page_id && $p->isClosed($now))
            ->sortByDesc(fn($p) => $p->ends_at->timestamp);
        foreach ($closed as $page) {
            $seen = [$page->id => true];
            $next = $pages->get($page->fallback_page_id);
            while ($next && !isset($seen[$next->id])) {
                $seen[$next->id] = true;
                if ($next->status === 'published' && $next->hasStarted($now) && !$next->isClosed($now)) {
                    return [$next, 'fallback'];
                }
                $next = $next->fallback_page_id ? $pages->get($next->fallback_page_id) : null;
            }
        }

        $default = $pages->first(fn($p) => $p->is_default && $p->status === 'published' && $p->is_active);
        return [$default, 'default'];
    }

    /**
     * Seller list state of each page: live (the store page now) | scheduled | closed | inactive | open (a normal page
     * customers can open by link).
     *
     * @return array<int, string>
     */
    public static function scheduleStates(int $sellerId, ?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $pages = self::where('seller_id', $sellerId)->get()->keyBy('id');
        [$live] = self::pickLive($sellerId, $now, $pages);
        $out = [];
        foreach ($pages as $p) {
            if ($live && $live->id === $p->id) {
                $out[$p->id] = 'live';
            } elseif ($p->isClosed($now)) {
                $out[$p->id] = 'closed';
            } elseif ($p->is_active && !$p->hasStarted($now)) {
                $out[$p->id] = 'scheduled';
            } elseif ($p->isOpen($now)) {
                $out[$p->id] = 'open';
            } else {
                $out[$p->id] = 'inactive';
            }
        }
        return $out;
    }

    /** Promote the draft to published (also the scheduled publish). */
    public function publishDraft(): void
    {
        $this->published_json = $this->draft_json;
        $this->status = 'published';
        $this->published_at = now();
        $this->scheduled_publish_at = null;
        $this->save();
    }

    /** Saved settings over the defaults (unknown keys dropped). */
    public function headerSettings(): array
    {
        $saved = is_array($this->settings) ? $this->settings : [];
        $out = [];
        foreach (self::SETTINGS as $key => $default) {
            $out[$key] = array_key_exists($key, $saved) ? filter_var($saved[$key], FILTER_VALIDATE_BOOLEAN) : $default;
        }
        return $out;
    }

    /**
     * The default store page: one section with a grid of the seller's products (newest first). The editor fills the
     * remaining block keys (normalizeConfig), the resolver reads these.
     */
    public static function defaultLayout(): array
    {
        $grid = ['app' => 2, 'tablet' => 3, 'web' => 5];
        return [
            'sections' => [[
                'id' => 'sec_store_products',
                'type' => 'product_slider',
                'active' => true,
                'margin_top' => 0,
                'margin_bottom' => 16,
                'border_radius' => 0,
                'platforms' => ['app' => true, 'tablet' => true, 'web' => true],
                'blocks' => [[
                    'id' => 'blk_store_products',
                    'type' => 'product_slider',
                    'layout' => 'grid',
                    'config' => [
                        'data_source' => 'all',
                        'limit' => 50,
                        'variant' => 'default',
                        'grid_columns' => $grid,
                        'section_title' => (object) [],
                        'section_subtitle' => (object) [],
                    ],
                ]],
            ]],
        ];
    }

    /** Row values of a seller's default page (published at once). */
    public static function defaultRow(int $sellerId, int $moduleId): array
    {
        $json = json_encode(self::defaultLayout());
        return [
            'seller_id' => $sellerId,
            'module_id' => $moduleId ?: 1,
            'name' => 'Store page',
            'slug' => 'store',
            'title' => json_encode((object) []), // empty = the store name
            'settings' => json_encode(self::SETTINGS),
            'draft_json' => $json,
            'published_json' => $json,
            'status' => 'published',
            'is_active' => 1,
            'is_default' => 1,
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /** Gives a seller its default page when it has none (new sellers; safe to call again). */
    public static function ensureDefaultFor(Seller $seller): void
    {
        try {
            if (!Schema::hasTable('seller_pages')) {
                return;
            }
            if (DB::table('seller_pages')->where('seller_id', $seller->id)->where('is_default', 1)->exists()) {
                return;
            }
            $row = self::defaultRow((int) $seller->id, (int) $seller->module_id);
            if (DB::table('seller_pages')->where('seller_id', $seller->id)->where('slug', 'store')->exists()) {
                $row['slug'] = 'store-' . Str::lower(Str::random(4));
            }
            DB::table('seller_pages')->insert($row);
        } catch (\Throwable $e) {
            Log::warning('Seller default page not created', ['seller_id' => $seller->id, 'error' => $e->getMessage()]);
        }
    }
}
