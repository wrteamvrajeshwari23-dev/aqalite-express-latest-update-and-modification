<?php

namespace App\Helpers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Country;
use App\Models\HomeLayout;
use App\Models\Language;
use App\Models\PageLayout;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerPage;
use App\Models\Setting;
use App\Services\LanguageService;
use App\Support\HomeBuilder\HeaderGradient;
use App\Support\HomeBuilder\HomeEffect;
use App\Support\HomeBuilder\ModuleButtonColors;
use App\Support\HomeBuilder\SellerRedirects;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Turns a module's stored Home Builder layout (or a Page Builder page) into the customer response.
 *
 *  - Picks the layout that is live for the module right now (schedule window -> alternate of the most
 *    recently closed layout -> module default); see pickLayout().
 *  - Category-wise layouts: builds the category tabs and serves the requested tab's layout.
 *  - Hydrates every block: products (per data source, limited to sellers delivering to the customer),
 *    categories, brands, nearby sellers, countries of origin, banners, redirects.
 *  - legacyShop(): the old GET /customer/shop shape (sliders / offers / sections / lists), derived from
 *    the live layout, so app builds released before the Home Builder keep working.
 *
 * Layouts are resolved by module + location.
 */
class HomeLayoutResolver
{
    private const CONFIG_KEYS = [
        'banner_slider'    => ['carousel_style', 'indicator', 'auto_scroll', 'infinite_loop', 'speed_ms', 'image_aspect'],
        'grid_banner'      => ['variant', 'section_title', 'text_color', 'background_color', 'background_image_url', 'bg_image_aspect', 'block_padding', 'grid_columns', 'grid_gap', 'grid_rows', 'grid_layout_type', 'tile_radius', 'image_aspect'],
        'category_section' => ['variant', 'text_color', 'item_text_color', 'background_color', 'background_image_url', 'bg_image_aspect', 'grid_columns', 'category_gap', 'category_radius', 'section_title', 'limit'],
        'product_slider'   => ['variant', 'section_title', 'section_subtitle', 'data_source', 'limit', 'grid_columns', 'product_grid_gap', 'product_card_radius', 'block_padding', 'background_image_url', 'background_color', 'text_color', 'image_aspect', 'shuffle_products'],
        'product_tabs'     => ['variant', 'section_title', 'limit', 'grid_columns', 'product_grid_gap', 'product_card_radius', 'block_padding', 'background_image_url', 'background_color', 'text_color', 'image_aspect', 'tab_style', 'tab_image_aspect', 'active_indicator', 'active_bg_style', 'active_tab_color', 'active_tab_color_2', 'active_outline_color', 'active_bg_image_url', 'active_bg_image_aspect', 'tab_text_color', 'active_tab_text_color', 'tab_animation'],
        'brand_section'    => ['variant', 'text_color', 'item_text_color', 'background_color', 'background_image_url', 'bg_image_aspect', 'grid_columns', 'brand_gap', 'brand_radius', 'show_name', 'section_title', 'limit'],
        'seller_section'   => ['variant', 'section_title', 'text_color', 'item_text_color', 'background_color', 'background_image_url', 'bg_image_aspect', 'grid_columns', 'limit', 'show_distance'],
        'country_section'  => ['variant', 'section_title', 'text_color', 'item_text_color', 'background_color', 'background_image_url', 'bg_image_aspect', 'grid_columns', 'limit'],
        'text_section'     => ['text_align', 'text_color', 'background_color', 'section_title', 'section_subtitle'],
        'title_image'      => ['image_aspect'],
    ];

    private const COLOR_KEYS = ['text_color', 'item_text_color', 'background_color', 'active_tab_color', 'active_tab_color_2', 'active_outline_color', 'tab_text_color', 'active_tab_text_color'];
    private const DEVICE_KEYS = ['grid_columns', 'grid_gap', 'grid_rows', 'category_gap', 'category_radius', 'brand_gap', 'brand_radius', 'product_grid_gap'];
    private const DEVICE_DEFAULTS = ['grid_rows' => ['app' => 1, 'tablet' => 1, 'web' => 1]];
    private const PLATFORMS = ['app', 'tablet', 'web'];
    private const IMAGE_ASPECT_DEFAULTS = ['app' => '16:9', 'tablet' => '16:9', 'web' => '3:1'];
    private const LAYOUT_TYPES = ['category_section', 'product_slider', 'product_tabs', 'brand_section', 'seller_section', 'country_section'];
    private const TITLED_TYPES = ['grid_banner', 'category_section', 'product_slider', 'product_tabs', 'brand_section', 'seller_section', 'country_section', 'text_section'];
    private const TABS_MAX = 8;
    private const TAB_LIMIT_MAX = 20;
    private const REDIRECT_SORTS = ['new', 'popular', 'price_low', 'price_high', 'discount'];
    /** Uploaded/legacy image prefixes stored as storage-relative paths in layout JSON. */
    private const IMAGE_PREFIXES = ['home_builder/', 'page_builder/', 'sliders/', 'offers/', 'sections/'];

    public const DATA_SOURCES = ['manual', 'all', 'new_arrivals', 'discounted', 'top_selling', 'best_rated', 'recently_visited', 'category', 'brand'];

    private int $moduleId;
    private string $langId;
    private string $defaultLangId;
    private ?string $device = null;
    private int $sectionOffset = 0;
    private ?int $sectionLimit = null;
    private int $totalSections = 0;

    // Request context
    private array $sellerIds = [0];
    /** False for listing endpoints that apply their own seller/location filtering. */
    private bool $restrictSellers = true;
    private int $userId = 0;
    /** Seller page (forSeller): every block shows only this seller's data; null = a normal (marketplace) layout. */
    private ?int $sellerScope = null;
    /** Category ids that hold the scoped seller's visible products, plus their ancestors. */
    private ?array $sellerCategoryIds = null;
    private ?float $latitude = null;
    private ?float $longitude = null;
    /** Category subtree the active category tab limits dynamic product sources to. */
    private ?array $tabCategoryScope = null;

    private array $pageServableCache = [];
    private array $pageSlugCache = [];
    private array $productSlugCache = [];
    /** Seller id => approved seller row of a `seller` redirect (null = not an approved seller of the module). */
    private array $sellerCache = [];
    private ?array $categoryIndex = null;

    public function __construct(?int $moduleId = null, $langId = null)
    {
        $this->moduleId = (int) ($moduleId ?: (request()->header('X-Module-Id') ?: 1));
        $default = app(LanguageService::class)->getDefaultLanguage();
        $this->defaultLangId = (string) ($default->id ?? '4');
        $this->langId = (string) ($langId ?? (app()->bound('lang_id') ? app('lang_id') : $this->defaultLangId));
    }

    public function forDevice(?string $device): self
    {
        $this->device = in_array($device, self::PLATFORMS, true) ? $device : null;
        return $this;
    }

    /** Paging over sections: offset + limit (limit 0/null = all). */
    public function sectionWindow(int $offset = 0, ?int $limit = null): self
    {
        $this->sectionOffset = max(0, $offset);
        $this->sectionLimit = ($limit === null || $limit <= 0) ? null : $limit;
        return $this;
    }

    public function forLocation($latitude, $longitude, int $userId = 0): self
    {
        $this->latitude = is_numeric($latitude) ? (float) $latitude : null;
        $this->longitude = is_numeric($longitude) ? (float) $longitude : null;
        $this->userId = $userId;
        $ids = ($this->latitude !== null && $this->longitude !== null)
            ? CommonHelper::getSellerIds($this->latitude, $this->longitude)
            : [];
        $ids = is_array($ids) ? $ids : (method_exists($ids, 'toArray') ? $ids->toArray() : (array) $ids);
        $this->sellerIds = array_values(array_filter(array_map('intval', $ids))) ?: [0];
        if ($this->sellerScope !== null) {
            $this->sellerIds = [$this->sellerScope];
        }
        return $this;
    }

    /**
     * Seller page: products, categories, brands and countries come from this seller only (whatever the location), the
     * "Nearby stores" block is empty and links stay inside the store (see redirectFields). Call before or after
     * forLocation.
     */
    public function forSeller(int $sellerId): self
    {
        $this->sellerScope = $sellerId;
        $this->sellerIds = [$sellerId];
        $this->restrictSellers = true;
        return $this;
    }

    /** Product ids for listings ("view all") that filter sellers themselves. */
    public function withoutSellerRestriction(): self
    {
        $this->restrictSellers = false;
        return $this;
    }

    /** Ordered product ids of a live-layout product block (legacy section id or block id); null if not found. */
    public function sectionProductIds($sectionId, int $limit = 500): ?array
    {
        $cfg = $this->findProductBlockConfig($sectionId);
        return $cfg === null ? null : $this->productIds($cfg, $limit);
    }

    public function hasDeliverableSellers(): bool
    {
        return $this->sellerIds !== [0];
    }

    /* ======================================================================================
     * Which layout is live
     * ==================================================================================== */

    /** All layouts of the module, keyed by id (a module holds a handful). */
    private static function moduleLayouts(int $moduleId)
    {
        return HomeLayout::withoutGlobalScopes()->where('module_id', $moduleId)->get()->keyBy('id');
    }

    private static function inWindow(HomeLayout $l, Carbon $now): bool
    {
        return $l->status === 'published' && $l->is_active && $l->hasWindow()
            && ($l->starts_at === null || $l->starts_at->lte($now))
            && ($l->ends_at === null || $l->ends_at->gt($now));
    }

    private static function isClosed(HomeLayout $l, Carbon $now): bool
    {
        return $l->ends_at !== null && $l->ends_at->lte($now);
    }

    /**
     * The layout live for a module at $now, plus why ('window' | 'fallback' | 'default'):
     *  1. a published, active layout inside its live window (latest start wins);
     *  2. else the alternate ("fallback") of the most recently closed layout - it takes over
     *     automatically; chains are followed if that alternate has closed too;
     *  3. else the module's default layout.
     *
     * @return array{0: ?HomeLayout, 1: string}
     */
    public static function pickLayout(int $moduleId, ?Carbon $now = null, $layouts = null): array
    {
        $now = $now ?: Carbon::now();
        $layouts = $layouts ?? self::moduleLayouts($moduleId);

        $windowed = $layouts->filter(fn($l) => self::inWindow($l, $now))
            ->sortByDesc(fn($l) => [$l->starts_at ? $l->starts_at->timestamp : 0, $l->published_at ? $l->published_at->timestamp : 0, $l->id]);
        if ($windowed->isNotEmpty()) {
            return [$windowed->first(), 'window'];
        }

        $closed = $layouts->filter(fn($l) => $l->status === 'published' && $l->fallback_layout_id && self::isClosed($l, $now))
            ->sortByDesc(fn($l) => $l->ends_at->timestamp);
        foreach ($closed as $layout) {
            $seen = [$layout->id => true];
            $next = $layouts->get($layout->fallback_layout_id);
            while ($next && !isset($seen[$next->id])) {
                $seen[$next->id] = true;
                $started = $next->starts_at === null || $next->starts_at->lte($now);
                if ($next->status === 'published' && $started && !self::isClosed($next, $now)) {
                    return [$next, 'fallback'];
                }
                $next = $next->fallback_layout_id ? $layouts->get($next->fallback_layout_id) : null;
            }
        }

        $default = $layouts->first(fn($l) => $l->is_default && $l->status === 'published');
        return [$default, 'default'];
    }

    /**
     * Admin list state of each layout: live | scheduled | closed | inactive.
     *
     * @return array<int, array{state: string, is_live: bool}>
     */
    public static function scheduleStates(int $moduleId, ?Carbon $now = null): array
    {
        $now = $now ?: Carbon::now();
        $layouts = self::moduleLayouts($moduleId);
        [$live] = self::pickLayout($moduleId, $now, $layouts);

        $out = [];
        foreach ($layouts as $l) {
            if ($live && $live->id === $l->id) {
                $state = 'live';
            } elseif (self::isClosed($l, $now)) {
                $state = 'closed';
            } elseif ($l->is_active && $l->starts_at !== null && $l->starts_at->gt($now)) {
                $state = 'scheduled';
            } else {
                $state = 'inactive';
            }
            $out[$l->id] = ['state' => $state, 'is_live' => $state === 'live'];
        }
        return $out;
    }

    /* ======================================================================================
     * Customer responses
     * ==================================================================================== */

    /** GET customer/home_layout payload. */
    public function resolveHome($categoryKey = null): array
    {
        [$layout, $reason] = self::pickLayout($this->moduleId);

        $base = [
            'layout' => $this->emptyLayout(),
            'total_sections' => 0,
            'offset' => $this->sectionOffset,
            'limit' => $this->sectionLimit ?? 0,
            'module_id' => $this->moduleId,
            'home_layout_id' => null,
            'home_layout_name' => null,
            'home_type' => HomeLayout::TYPE_MODULE,
            'category_tabs' => [],
            'active_category_id' => null,
            'search_suggestions' => [],
            'served_by' => null,
        ];
        if (!$layout) {
            return $base;
        }

        $base['home_layout_id'] = $layout->id;
        $base['home_layout_name'] = $layout->name;
        $base['home_type'] = $layout->home_type;
        $base['served_by'] = $reason;

        if ($layout->isCategoryWise()) {
            [$tabs, $activeKey, $config] = $this->pickCategoryLayout($layout, $categoryKey);
            $base['category_tabs'] = $tabs;
            $base['active_category_id'] = $activeKey;
        } else {
            $config = is_array($layout->published_json) ? $layout->published_json : [];
        }

        $base['layout'] = $this->populate($config);
        $base['total_sections'] = $this->totalSections;
        $base['search_suggestions'] = $this->searchSuggestions($config);
        return self::absolutizeImageUrls($base);
    }

    /** Effect over a whole page (Page Builder, store pages): the same keys as a section's, sent only when one shows. */
    private static function pageEffect(array $config, ?string $device = null): array
    {
        $fields = HomeEffect::fields($config, $device);
        $shows = $fields['effect'] !== 'none' || $fields['effect_second']['effect'] !== 'none' || isset($fields['effect_more']);

        return $shows ? $fields : [];
    }

    /** GET customer/page_builder payload for a published page. */
    public function resolvePage(PageLayout $page): array
    {
        $config = is_array($page->published_json) ? $page->published_json : [];
        $layout = $this->populate($config);
        return self::absolutizeImageUrls([
            'page' => [
                'id' => $page->id,
                'slug' => $page->slug,
                'name' => $page->name,
                'title' => $this->flattenText($page->title ?? ''),
                'header_color' => $page->header_color ?: '#FFFFFF',
                'title_color' => $page->title_color,
                'header_color_dark' => $page->header_color_dark,
                'title_color_dark' => $page->title_color_dark,
                'sections' => $layout['sections'],
            ] + self::pageEffect($config, $this->device),
            'total_sections' => $this->totalSections,
            'offset' => $this->sectionOffset,
            'limit' => $this->sectionLimit ?? 0,
            'module_id' => $this->moduleId,
        ]);
    }

    /** A seller's page: its sections (store data only, see forSeller), title (store name when blank) and header icons. */
    public function resolveSellerPage(SellerPage $page, Seller $seller, ?bool $isStorePage = null): array
    {
        $this->forSeller((int) $seller->id);
        $config = is_array($page->published_json) ? $page->published_json : [];
        $layout = $this->populate($config);
        $storeName = (string) ($seller->getTranslatedAttribute('store_name', $this->langId) ?: $seller->store_name);
        $title = $this->flattenText($page->title ?? '');
        $storeUrl = rtrim((string) Setting::get_value('website_url') ?: url('/'), '/') . '/seller/' . $seller->slug;
        $isStorePage = $isStorePage ?? (bool) $page->is_default;
        return self::absolutizeImageUrls([
            'page' => [
                'id' => $page->id,
                'slug' => $page->slug,
                'name' => $page->name,
                'is_default' => $isStorePage, // the store page right now (default page or a scheduled one)
                'ends_at' => $page->ends_at ? $page->ends_at->copy()->setTimezone('UTC')->format('Y-m-d\TH:i:s\Z') : null,
                'title' => $title !== '' ? $title : $storeName,
                'header_color' => $page->header_color ?: '',
                'title_color' => $page->title_color ?: '',
                'header_color_dark' => $page->header_color_dark ?: '',
                'title_color_dark' => $page->title_color_dark ?: '',
                'header' => $page->headerSettings(),
                'share_url' => $isStorePage && $page->is_default ? $storeUrl : $storeUrl . '/page/' . $page->slug,
                'sections' => $layout['sections'],
            ] + self::pageEffect($config, $this->device),
            'seller' => [
                'id' => (int) $seller->id,
                'name' => (string) ($seller->getTranslatedAttribute('name', $this->langId) ?: $seller->name),
                'store_name' => $storeName,
                'slug' => (string) $seller->slug,
                'logo_url' => (string) ($seller->logo_url ?? ''),
            ] + $this->storeInfo($seller, $page->headerSettings()['show_store_info']),
            'total_sections' => $this->totalSections,
            'offset' => $this->sectionOffset,
            'limit' => $this->sectionLimit ?? 0,
            'module_id' => $this->moduleId,
        ]);
    }

    /**
     * Store details behind the page's "i" icon: address, daily timings and the rating of the store's products. The page
     * setting show_store_info is the seller's consent to publish them; off = address '', timings null, rating 0.
     */
    private function storeInfo(Seller $seller, bool $show): array
    {
        if (!$show) {
            return ['address' => '', 'timings' => null, 'rating' => 0.0, 'rating_count' => 0];
        }
        $timings = json_decode((string) $seller->pickup_store_timings, true);
        $rating = DB::table('product_ratings as pr')->join('products as p', 'p.id', '=', 'pr.product_id')
            ->where('p.seller_id', $seller->id)->where('pr.status', 1)
            ->selectRaw('AVG(pr.rate) as average, COUNT(*) as total')->first();
        return [
            'address' => (string) ($seller->formatted_address ?: $seller->street),
            'timings' => !empty($timings['opening_time']) && !empty($timings['closing_time'])
                ? ['opening_time' => (string) $timings['opening_time'], 'closing_time' => (string) $timings['closing_time']] : null,
            'rating' => round((float) $rating->average, 1),
            'rating_count' => (int) $rating->total,
        ];
    }

    /**
     * Header module buttons: on/off flag, "same as light" flag and background / icon / text of the selected and
     * the other buttons (light + dark). Off = every colour '' (clients use their system theme colours); on = every
     * colour filled, a dark one falling back to the light one. See ModuleButtonColors.
     */
    private static function moduleButtonColors(array $cfg): array
    {
        return ModuleButtonColors::apiFields($cfg);
    }

    /** The dark-theme colour, or the light-theme one when the admin left the dark one blank. */
    private static function darkOrLight($dark, $light): string
    {
        $dark = trim((string) $dark);
        return $dark !== '' ? $dark : (string) $light;
    }

    private function emptyLayout(): array
    {
        return [
            'sections' => [], 'background_theme' => 'color', 'background_color' => '#FFFFFF',
            'background_image_url' => ['app' => '', 'tablet' => '', 'web' => ''], 'text_color' => '#000000', 'header_icon_url' => '',
            'background_color_dark' => '', 'text_color_dark' => '',
            'background_fill' => 'solid', 'background_gradient' => null, 'background_gradient_dark' => null,
            'background_gradient_css' => '', 'background_gradient_dark_css' => '',
        ] + ModuleButtonColors::blank() + HomeEffect::headerFields([]);
    }

    private function searchSuggestions(array $config): array
    {
        $list = [];
        foreach ((array) ($config['search_suggestions'] ?? []) as $s) {
            $text = trim($this->flattenText($s));
            if ($text !== '') {
                $list[] = $text;
            }
        }
        return array_slice(array_values(array_unique($list)), 0, 20);
    }

    /**
     * Category tabs of a category-wise layout + the active tab's config.
     *
     * @return array{0: array, 1: ?string, 2: array}
     */
    private function pickCategoryLayout(HomeLayout $layout, $requestedKey): array
    {
        $tabsRaw = is_array($layout->category_tabs_published) ? $layout->category_tabs_published : [];
        $layouts = is_array($layout->category_layouts_published) ? $layout->category_layouts_published : [];

        $systemIds = [];
        foreach ($tabsRaw as $tab) {
            if (($tab['kind'] ?? 'system') === 'system' && !empty($tab['category_id'])) {
                $systemIds[] = (int) $tab['category_id'];
            }
        }
        $categories = empty($systemIds) ? collect() : Category::withoutGlobalScopes()->whereIn('id', $systemIds)
            ->where('status', 1)->where('module_id', $this->moduleId)->get()->keyBy('id');

        $tabs = [];
        foreach ($tabsRaw as $tab) {
            if (!filter_var($tab['active'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            $key = (string) ($tab['key'] ?? ($tab['category_id'] ?? ''));
            $cfg = is_array($layouts[$key] ?? null) ? $layouts[$key] : [];
            if (($tab['kind'] ?? 'system') === 'system') {
                $cat = $categories->get((int) ($tab['category_id'] ?? 0));
                if (!$cat) {
                    continue;
                }
                $entry = ['id' => (string) $cat->id, 'kind' => 'system', 'name' => $cat->name, 'slug' => $cat->slug, 'image_url' => $cat->image_url];
            } else {
                $entry = ['id' => $key, 'kind' => 'custom', 'name' => $this->flattenText($tab['name'] ?? ''), 'slug' => '', 'image_url' => (string) ($tab['icon_url'] ?? '')];
            }
            $entry['background_theme'] = $cfg['background_theme'] ?? 'color';
            $entry['background_color'] = $cfg['background_color'] ?? '#FFFFFF';
            $entry['background_image_url'] = $this->deviceImages($cfg['background_image_url'] ?? '');
            $entry['text_color'] = $cfg['text_color'] ?? '#000000';
            // A blank dark colour falls back to the light one, so dark mode shows the admin's colour, not the app default.
            $entry['background_color_dark'] = self::darkOrLight($cfg['background_color_dark'] ?? '', $entry['background_color']);
            $entry['text_color_dark'] = self::darkOrLight($cfg['text_color_dark'] ?? '', $entry['text_color']);
            $entry['header_icon_url'] = $cfg['header_icon_url'] ?? '';
            $entry = array_merge($entry, HeaderGradient::apiFields($cfg, $entry['background_color'], $entry['background_color_dark']),
                self::moduleButtonColors($cfg), HomeEffect::headerFields($cfg, $this->device));
            $tabs[] = $entry;
        }

        if (empty($tabs)) {
            return [[], null, []];
        }
        $keys = array_column($tabs, 'id');
        $active = ($requestedKey !== null && $requestedKey !== '' && in_array((string) $requestedKey, $keys, true)) ? (string) $requestedKey : $keys[0];

        // Dynamic product sources of a system tab stay inside that category's subtree.
        $this->tabCategoryScope = ctype_digit($active) ? $this->categorySubtreeIds((int) $active) : null;

        $config = is_array($layouts[$active] ?? null) ? $layouts[$active] : [];
        return [$tabs, $active, $config];
    }

    /* ======================================================================================
     * Sections & blocks
     * ==================================================================================== */

    private function populate(array $config): array
    {
        $active = [];
        foreach ($config['sections'] ?? [] as $section) {
            if (!is_array($section) || !filter_var($section['active'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }
            if (!$this->builtForDevice($section)) {
                continue;
            }
            $active[] = $section;
        }
        $this->totalSections = count($active);
        $active = array_slice($active, $this->sectionOffset, $this->sectionLimit);

        $sections = [];
        foreach ($active as $section) {
            $blocks = $section['blocks'] ?? [];
            foreach ($blocks as &$block) {
                $this->populateBlock($block);
            }
            unset($block);
            $sections[] = [
                'id' => $section['id'] ?? null,
                'type' => $section['type'] ?? '',
                'margin_top' => $section['margin_top'] ?? 0,
                'margin_bottom' => $section['margin_bottom'] ?? 0,
                'border_radius_corners' => $this->pickCorners($section['border_radius'] ?? 0),
                'blocks' => $blocks,
            ];
        }

        $header = [
            'sections' => $sections,
            'background_theme' => $config['background_theme'] ?? 'color',
            'background_color' => $config['background_color'] ?? '#FFFFFF',
            'background_image_url' => $this->deviceImages($config['background_image_url'] ?? ''),
            'text_color' => $config['text_color'] ?? '#000000',
            // A blank dark colour falls back to the light one, so dark mode shows the admin's colour, not the app default.
            'background_color_dark' => self::darkOrLight($config['background_color_dark'] ?? '', $config['background_color'] ?? '#FFFFFF'),
            'text_color_dark' => self::darkOrLight($config['text_color_dark'] ?? '', $config['text_color'] ?? '#000000'),
            'header_icon_url' => $config['header_icon_url'] ?? '',
        ];
        // Solid colour or gradient (with the CSS for the website); see HeaderGradient.
        return array_merge($header, HeaderGradient::apiFields($config, $header['background_color'], $header['background_color_dark']),
            self::moduleButtonColors($config), HomeEffect::headerFields($config, $this->device));
    }

    private function populateBlock(array &$block): void
    {
        $type = $block['type'] ?? '';
        $cfg = is_array($block['config'] ?? null) ? $block['config'] : [];

        foreach (['section_title', 'section_subtitle'] as $tk) {
            if (isset($cfg[$tk])) {
                $cfg[$tk] = $this->flattenText($cfg[$tk], false);
            }
        }
        if (isset($cfg['background_image'])) {
            $cfg['background_image_url'] = $this->deviceImages($cfg['background_image']);
        }
        if (in_array($type, ['banner_slider', 'grid_banner', 'title_image', 'product_slider', 'product_tabs'], true)) {
            $cfg['image_aspect'] = $this->deviceAspects($cfg['image_aspect'] ?? null);
        }
        if ($type === 'product_tabs') {
            $square = ['app' => '1:1', 'tablet' => '1:1', 'web' => '1:1'];
            $cfg['tab_image_aspect'] = $this->deviceAspects($cfg['tab_image_aspect'] ?? null, $square);
            if (($cfg['tab_style'] ?? '') === 'pill') {
                $cfg['tab_style'] = 'text';
                $cfg['active_indicator'] = 'fill';
            }
            $cfg['tab_style'] = in_array($cfg['tab_style'] ?? '', ['icon_top', 'text'], true) ? $cfg['tab_style'] : 'icon_top';
            if (($cfg['active_indicator'] ?? '') === 'folder') {
                $cfg['active_indicator'] = 'outline';
            }
            $cfg['active_indicator'] = in_array($cfg['active_indicator'] ?? '', ['underline', 'fill', 'outline', 'none'], true) ? $cfg['active_indicator'] : 'underline';
            $bgStyles = $cfg['active_indicator'] === 'outline' ? ['none', 'solid', 'gradient', 'image'] : ['solid', 'gradient', 'image'];
            $cfg['active_bg_style'] = in_array($cfg['active_bg_style'] ?? '', $bgStyles, true) ? $cfg['active_bg_style'] : ($cfg['active_indicator'] === 'outline' ? 'none' : 'solid');
            $cfg['active_bg_image_url'] = $this->deviceImages($cfg['active_bg_image'] ?? '');
            $cfg['active_bg_image_aspect'] = $this->deviceAspects($cfg['active_bg_image_aspect'] ?? null, $square);
            foreach (['active_tab_color', 'active_tab_color_2', 'active_outline_color', 'tab_text_color', 'active_tab_text_color'] as $k) {
                $cfg[$k] = (string) ($cfg[$k] ?? '');
                $cfg[$k . '_dark'] = (string) ($cfg[$k . '_dark'] ?? '');
            }
            $cfg['tab_animation'] = in_array($cfg['tab_animation'] ?? '', ['none', 'fade', 'slide'], true) ? $cfg['tab_animation'] : 'fade';
        }
        if (in_array($type, ['grid_banner', 'category_section', 'brand_section', 'seller_section', 'country_section'], true)) {
            $cfg['bg_image_aspect'] = $this->deviceAspects($cfg['bg_image_aspect'] ?? null);
        }

        $cleanCfg = [];
        foreach (self::CONFIG_KEYS[$type] ?? [] as $key) {
            if (array_key_exists($key, $cfg)) {
                $cleanCfg[$key] = $cfg[$key];
            }
            // Dark-theme twin of every colour (blank = the app uses its own dark colour).
            if (in_array($key, self::COLOR_KEYS, true)) {
                $cleanCfg[$key . '_dark'] = (string) ($cfg[$key . '_dark'] ?? '');
            }
        }
        foreach (self::DEVICE_KEYS as $dk) {
            if (array_key_exists($dk, $cleanCfg)) {
                $cleanCfg[$dk] = $this->deviceNums($cleanCfg[$dk], self::DEVICE_DEFAULTS[$dk] ?? null);
            }
        }

        $cleanCfg = array_merge($cleanCfg, HomeEffect::fields($cfg, $this->device));

        $clean = ['id' => $block['id'] ?? null, 'type' => $type];
        if (in_array($type, self::LAYOUT_TYPES, true)) {
            $clean['layout'] = $block['layout'] ?? 'horizontal';
        }
        if (!empty($cleanCfg)) {
            $clean['config'] = $cleanCfg;
        }

        switch ($type) {
            case 'product_slider':
                $resolved = $this->resolveProducts($cfg);
                $clean['products'] = $resolved['products'];
                $clean['viewMorePreviewImages'] = $resolved['viewMorePreviewImages'];
                $clean = array_merge($clean, $this->sourceEcho($cfg));
                if (!empty($cfg['legacy_section_id'])) {
                    $clean['legacy_section_id'] = (int) $cfg['legacy_section_id'];
                }
                break;
            case 'product_tabs':
                $clean['tabs'] = $this->resolveTabs($block['items'] ?? [], $cfg);
                break;
            case 'category_section':
                $clean['categories'] = $this->resolveCategories($cfg);
                break;
            case 'brand_section':
                $clean['brands'] = $this->resolveBrands($cfg);
                break;
            case 'seller_section':
                $clean['sellers'] = $this->resolveSellers($cfg);
                break;
            case 'country_section':
                $clean['countries'] = $this->resolveCountries($cfg);
                break;
            case 'banner_slider':
            case 'grid_banner':
                $clean['items'] = $this->resolveItems($block['items'] ?? []);
                break;
            case 'title_image':
                $clean['images'] = $this->deviceImages($block['image'] ?? []);
                $clean += $this->redirectFields($cfg);
                break;
            case 'text_section':
                $clean += $this->redirectFields($cfg);
                break;
        }

        $block = $clean;
    }

    /* ======================================================================================
     * Products
     * ==================================================================================== */

    /** Ordered product ids a product source yields (visibility applied), at most $limit. */
    public function productIds(array $cfg, int $limit): array
    {
        $source = in_array($cfg['data_source'] ?? 'manual', self::DATA_SOURCES, true) ? $cfg['data_source'] : 'manual';
        if ($source === 'offer') {
            $source = 'discounted';
        }

        if ($source === 'manual') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($cfg['manual_product_ids'] ?? [])))));
            if (empty($ids)) {
                return [];
            }
            $visible = $this->baseQuery()->whereIn('p.id', $ids)->pluck('p.id')->map(fn($v) => (int) $v)->all();
            $visible = array_flip($visible);
            return array_slice(array_values(array_filter($ids, fn($id) => isset($visible[$id]))), 0, $limit);
        }

        if ($source === 'recently_visited') {
            if (!$this->userId) {
                return [];
            }
            $ids = DB::table('recently_visited_products')->where('user_id', $this->userId)
                ->orderByDesc('visited_at')->orderByDesc('created_at')->limit(50)->pluck('product_id')->map(fn($v) => (int) $v)->all();
            $cfg = ['data_source' => 'manual', 'manual_product_ids' => $ids];
            return $this->productIds($cfg, $limit);
        }

        $q = $this->baseQuery()->select('p.id');

        if ($source === 'category') {
            $cats = [];
            foreach ($this->sliderCategoryIds($cfg) as $cid) {
                foreach ($this->categorySubtreeIds($cid) as $sub) {
                    $cats[$sub] = true;
                }
            }
            if (empty($cats)) {
                return [];
            }
            $q->whereIn('p.category_id', array_keys($cats));
        } elseif ($source === 'brand') {
            $brands = array_values(array_filter(array_map('intval', (array) ($cfg['brand_ids'] ?? []))));
            if (empty($brands)) {
                return [];
            }
            $q->whereIn('p.brand_id', $brands);
        } else {
            // Dynamic sources: stay inside the active category tab, then apply the optional filter.
            if ($this->tabCategoryScope !== null) {
                $q->whereIn('p.category_id', $this->tabCategoryScope ?: [0]);
            }
            $this->applySourceFilter($q, $cfg);
        }

        if ($source === 'discounted') {
            $q->whereExists(function ($sub) {
                $sub->select(DB::raw(1))->from('product_variants as pv')->whereColumn('pv.product_id', 'p.id')
                    ->where('pv.discounted_price', '>', 0)->whereColumn('pv.discounted_price', '<', 'pv.price');
            });
        }

        if (filter_var($cfg['shuffle_products'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $q->inRandomOrder();
        } elseif ($source === 'top_selling') {
            $q->orderByDesc(DB::raw('(SELECT COUNT(oi.id) FROM order_items oi JOIN product_variants pv2 ON pv2.id = oi.product_variant_id WHERE pv2.product_id = p.id)'));
            $q->orderByDesc('p.id');
        } elseif ($source === 'best_rated') {
            $q->orderByDesc(DB::raw('(SELECT COALESCE(AVG(pr.rate),0) FROM product_ratings pr WHERE pr.product_id = p.id AND pr.status = 1)'));
            $q->orderByDesc('p.id');
        } else {
            $q->orderByDesc('p.id');
        }

        return $q->limit($limit)->pluck('p.id')->map(fn($v) => (int) $v)->all();
    }

    /** Visibility shared by every source: approved, active product/category/seller, deliverable seller, module. */
    private function baseQuery(): QueryBuilder
    {
        return DB::table('products as p')
            ->whereNull('p.deleted_at')
            ->where('p.status', 1)
            ->where('p.is_approved', 1)
            ->where('p.module_id', $this->moduleId)
            ->when($this->restrictSellers, fn($q) => $q->whereIn('p.seller_id', $this->sellerIds))
            ->whereExists(fn($q) => $q->select(DB::raw(1))->from('categories')->whereColumn('categories.id', 'p.category_id')->where('categories.status', 1))
            ->whereExists(fn($q) => $q->select(DB::raw(1))->from('sellers')->whereColumn('sellers.id', 'p.seller_id')->where('sellers.status', 1));
    }

    private function resolveProducts(array $cfg): array
    {
        $limit = (int) ($cfg['limit'] ?? 10);
        $limit = $limit > 0 ? min($limit, 50) : 10;

        // Three extra rows feed the "view more" preview thumbnails.
        $ids = $this->productIds($cfg, $limit + 3);
        $shown = array_slice($ids, 0, $limit);
        $extra = array_slice($ids, $limit);

        $products = empty($shown) ? [] : CommonHelper::getProductCards($shown, $this->sellerIds, $this->userId, $this->moduleId, $limit);

        $preview = [];
        if (!empty($extra)) {
            $images = Product::withoutGlobalScopes()->whereIn('id', $extra)->pluck('image', 'id')->all();
            // Same fallback the product cards use: first gallery image when the product has no primary image.
            $missing = array_values(array_filter($extra, fn($id) => empty($images[$id])));
            if (!empty($missing)) {
                foreach (DB::table('product_images')->whereIn('product_id', $missing)->orderBy('id')->get(['product_id', 'image']) as $row) {
                    if (empty($images[$row->product_id]) && !empty($row->image)) {
                        $images[$row->product_id] = $row->image;
                    }
                }
            }
            foreach ($extra as $id) {
                if (!empty($images[$id])) {
                    $preview[] = \App\Helpers\MediaStorage::url($images[$id]);
                }
            }
        }

        return ['products' => array_values($products), 'viewMorePreviewImages' => $preview];
    }

    private function resolveTabs(array $items, array $blockCfg): array
    {
        $tabs = [];
        foreach (array_slice(array_values($items), 0, self::TABS_MAX) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $tabCfg = is_array($item['config'] ?? null) ? $item['config'] : [];
            $cfg = array_merge(
                ['limit' => $blockCfg['limit'] ?? 10],
                array_filter($tabCfg, fn($v, $k) => $k !== 'limit' || ($v !== null && $v !== ''), ARRAY_FILTER_USE_BOTH)
            );
            $cfg['limit'] = min(max(1, (int) ($cfg['limit'] ?? 10)), self::TAB_LIMIT_MAX);
            $resolved = $this->resolveProducts($cfg);
            $tabs[] = array_merge([
                'id' => $item['id'] ?? null,
                'title' => $this->flattenText($item['title'] ?? ''),
                'images' => $this->deviceImages($item['image'] ?? []),
                'data_source' => $cfg['data_source'] ?? 'manual',
                'limit' => $cfg['limit'],
                'products' => $resolved['products'],
                'viewMorePreviewImages' => $resolved['viewMorePreviewImages'],
            ], $this->sourceEcho($cfg));
        }
        return $tabs;
    }

    private function sliderCategoryIds(array $cfg): array
    {
        $ids = $cfg['slider_category_ids'] ?? [];
        $ids = is_array($ids) ? $ids : [];
        if (empty($ids) && isset($cfg['category_id']) && $cfg['category_id'] !== '') {
            $ids = [$cfg['category_id']];
        }
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    private function sourceFilter(array $cfg): ?array
    {
        $type = $cfg['filter_type'] ?? 'none';
        if (!in_array($type, ['category', 'brand'], true)) {
            return null;
        }
        $raw = $cfg[$type === 'category' ? 'filter_category_ids' : 'filter_brand_ids'] ?? [];
        $ids = array_values(array_unique(array_filter(array_map('intval', is_array($raw) ? $raw : []))));
        if (empty($ids)) {
            return null;
        }
        if ($type === 'category') {
            $expanded = [];
            foreach ($ids as $id) {
                foreach ($this->categorySubtreeIds($id) as $sub) {
                    $expanded[$sub] = true;
                }
            }
            $ids = array_keys($expanded);
        }
        return ['type' => $type, 'mode' => ($cfg['filter_mode'] ?? 'include') === 'exclude' ? 'exclude' : 'include', 'ids' => $ids];
    }

    private function applySourceFilter(QueryBuilder $q, array $cfg): void
    {
        $filter = $this->sourceFilter($cfg);
        if ($filter === null) {
            return;
        }
        $column = 'p.' . ($filter['type'] === 'category' ? 'category_id' : 'brand_id');
        if ($filter['mode'] === 'exclude') {
            $q->where(fn($w) => $w->whereNotIn($column, $filter['ids'])->orWhereNull($column));
        } else {
            $q->whereIn($column, $filter['ids']);
        }
    }

    /** Source ids echoed so a "view more" screen can reproduce the list through customer/products. */
    private function sourceEcho(array $cfg): array
    {
        $echo = $this->sourceEchoIds($cfg);
        if ($this->sellerScope !== null) {
            $echo['seller_id'] = (string) $this->sellerScope; // "view more" = this store's list
        }
        return $echo;
    }

    private function sourceEchoIds(array $cfg): array
    {
        $source = $cfg['data_source'] ?? 'manual';
        if ($source === 'manual') {
            return ['manual_product_ids' => implode(',', array_map('intval', (array) ($cfg['manual_product_ids'] ?? [])))];
        }
        if ($source === 'category') {
            return ['category_ids' => implode(',', $this->sliderCategoryIds($cfg))];
        }
        if ($source === 'brand') {
            return ['brand_ids' => implode(',', array_map('intval', (array) ($cfg['brand_ids'] ?? [])))];
        }
        $filter = $this->sourceFilter($cfg);
        if ($filter === null) {
            return [];
        }
        $echo = [($filter['type'] === 'category' ? 'category_ids' : 'brand_ids') => implode(',', $filter['ids'])];
        if ($filter['mode'] === 'exclude') {
            $echo['filter_mode'] = 'exclude';
        }
        return $echo;
    }

    /** The category and every active descendant (BFS), within the module. */
    public function categorySubtreeIds(int $rootId): array
    {
        static $children = [];
        $key = $this->moduleId;
        if (!isset($children[$key])) {
            $children[$key] = [];
            foreach (DB::table('categories')->where('module_id', $this->moduleId)->where('status', 1)->get(['id', 'parent_id']) as $c) {
                $children[$key][(int) $c->parent_id][] = (int) $c->id;
            }
        }
        $out = [$rootId => true];
        $queue = [$rootId];
        while ($queue) {
            $id = array_shift($queue);
            foreach ($children[$key][$id] ?? [] as $child) {
                if (!isset($out[$child])) {
                    $out[$child] = true;
                    $queue[] = $child;
                }
            }
        }
        return array_keys($out);
    }

    /* ======================================================================================
     * Lists: categories, brands, sellers, countries
     * ==================================================================================== */

    private function listLimit(array $cfg, int $default = 12): int
    {
        $n = (int) ($cfg['limit'] ?? $default);
        return $n > 0 ? min($n, 50) : $default;
    }

    private static function color($v)
    {
        return $v === 'transparent' ? '#00000000' : $v;
    }

    private function resolveCategories(array $cfg): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($cfg['category_ids'] ?? []))));
        $q = Category::withoutGlobalScopes()->where('status', 1)->where('module_id', $this->moduleId);
        if ($this->sellerScope !== null) {
            // Seller page: only categories that hold this seller's products (or their parents).
            $allowed = $this->sellerCategoryIds();
            $ids = array_values(array_filter($ids, fn($id) => in_array($id, $allowed, true)));
            if (empty($ids)) {
                // Automatic: the categories its products are listed in.
                $q->whereIn('id', $this->sellerProductCategoryIds() ?: [0])->orderBy('row_order')->limit($this->listLimit($cfg));
            } else {
                $q->whereIn('id', $ids)->orderByRaw('FIELD(id,' . implode(',', $ids) . ')');
            }
        } elseif (empty($ids)) {
            // Automatic: the module's top-level categories.
            $q->where('parent_id', 0)->orderBy('row_order')->limit($this->listLimit($cfg));
        } else {
            $q->whereIn('id', $ids)->orderByRaw('FIELD(id,' . implode(',', $ids) . ')');
        }
        $cats = $q->get();
        if ($cats->isEmpty()) {
            return [];
        }
        $withChild = array_flip(Category::withoutGlobalScopes()->whereIn('parent_id', $cats->pluck('id'))->where('status', 1)
            ->distinct()->pluck('parent_id')->map(fn($v) => (int) $v)->all());

        $scope = $this->sellerScope;
        return $cats->map(fn($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'subtitle' => $c->subtitle,
            'slug' => $c->slug,
            'image_url' => $c->image_url,
            // Seller page: open the store's product list of this category (customer/products?seller_id=&category_id=).
            'has_child' => $scope === null && isset($withChild[(int) $c->id]),
            'background_color_for_light_theme' => self::color($c->background_color_for_light_theme),
            'background_color_for_dark_theme' => self::color($c->background_color_for_dark_theme),
        ] + ($scope !== null ? ['seller_id' => $scope] : []))->values()->all();
    }

    private function resolveBrands(array $cfg): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($cfg['brand_ids'] ?? []))));
        $q = Brand::withoutGlobalScopes()->where('status', 1)->where('module_id', $this->moduleId);
        if ($this->sellerScope !== null && !empty($ids)) {
            $sold = $this->baseQuery()->whereIn('p.brand_id', $ids)->distinct()->pluck('p.brand_id')->map(fn($v) => (int) $v)->all();
            $ids = array_values(array_filter($ids, fn($id) => in_array($id, $sold, true)));
            if (empty($ids)) {
                return [];
            }
        }
        if (empty($ids)) {
            // Automatic: brands with deliverable products.
            $sellerIds = $this->sellerIds;
            $q->whereExists(function ($sub) use ($sellerIds) {
                $sub->select(DB::raw(1))->from('products')->whereColumn('products.brand_id', 'brands.id')
                    ->whereIn('products.seller_id', $sellerIds)->where('products.status', 1)->where('products.is_approved', 1)
                    ->whereExists(fn($c) => $c->select(DB::raw(1))->from('categories')->whereColumn('categories.id', 'products.category_id')->where('categories.status', 1));
            })->orderBy('id')->limit($this->listLimit($cfg));
        } else {
            $q->whereIn('id', $ids)->orderByRaw('FIELD(id,' . implode(',', $ids) . ')');
        }
        $scope = $this->sellerScope;
        return $q->get()->map(fn($b) => [
            'id' => $b->id,
            'name' => $b->name,
            'image_url' => $b->image_url,
            'background_color_for_light_theme' => self::color($b->background_color_for_light_theme),
            'background_color_for_dark_theme' => self::color($b->background_color_for_dark_theme),
        ] + ($scope !== null ? ['seller_id' => $scope] : []))->values()->all();
    }

    /** Nearby sellers delivering to the customer, closest first. */
    private function resolveSellers(array $cfg): array
    {
        if ($this->sellerScope !== null || $this->latitude === null || $this->longitude === null || !$this->hasDeliverableSellers()) {
            return [];
        }
        $lat = $this->latitude;
        $lng = $this->longitude;
        $moduleId = $this->moduleId;
        $sellers = Seller::withoutGlobalScopes()
            ->select('sellers.id', 'sellers.name', 'sellers.store_name', 'sellers.slug', 'sellers.logo',
                DB::raw('ROUND(6371 * acos(LEAST(1, cos(radians(?)) * cos(radians(sellers.latitude)) * cos(radians(sellers.longitude) - radians(?)) + sin(radians(?)) * sin(radians(sellers.latitude)))), 2) AS distance'),
                'cities.max_deliverable_distance')
            ->addBinding([$lat, $lng, $lat], 'select')
            ->leftJoin('cities', 'sellers.city_id', 'cities.id')
            ->where('sellers.status', Seller::$statusActive)
            ->where('sellers.module_id', $moduleId)
            ->whereIn('sellers.id', $this->sellerIds)
            ->withCount(['products as total_products' => function ($query) use ($moduleId) {
                $query->where('status', 1)->where('is_approved', 1)->where('module_id', $moduleId)
                    ->whereHas('category', fn($c) => $c->where('status', 1));
            }])
            ->orderBy('distance')
            ->limit($this->listLimit($cfg, 10))
            ->get();

        return $sellers->map(fn($s) => [
            'id' => $s->id,
            'name' => $s->name,
            'store_name' => $s->store_name,
            'slug' => $s->slug,
            'logo_url' => $s->logo_url,
            'distance' => (float) $s->distance,
            'max_deliverable_distance' => $s->max_deliverable_distance,
            'total_products' => (int) $s->total_products,
        ])->values()->all();
    }

    /** Countries of origin of deliverable products. */
    private function resolveCountries(array $cfg): array
    {
        $sellerIds = $this->sellerIds;
        $moduleId = $this->moduleId;
        return Country::where('status', 1)
            ->whereExists(function ($sub) use ($sellerIds, $moduleId) {
                $sub->select(DB::raw(1))->from('products')->whereColumn('products.made_in', 'countries.id')
                    ->whereIn('products.seller_id', $sellerIds)->where('products.status', 1)
                    ->where('products.module_id', $moduleId)->where('products.is_approved', 1)
                    ->whereExists(fn($c) => $c->select(DB::raw(1))->from('categories')->whereColumn('categories.id', 'products.category_id')->where('categories.status', 1));
            })
            ->orderBy('id')->limit($this->listLimit($cfg))->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'logo_url' => $c->logo_url,
                'background_color_for_light_theme' => self::color($c->background_color_for_light_theme),
                'background_color_for_dark_theme' => self::color($c->background_color_for_dark_theme),
            ])->values()->all();
    }

    /* ======================================================================================
     * Banners & redirects
     * ==================================================================================== */

    private function resolveItems(array $items): array
    {
        return array_values(array_map(fn($item) => ['images' => $this->deviceImages($item['image'] ?? [])] + $this->redirectFields($item), array_filter($items, 'is_array')));
    }

    private function redirectFields(array $src): array
    {
        if ($this->sellerScope !== null) {
            return $this->sellerRedirectFields($src);
        }
        $type = $src['redirect_type'] ?? 'none';
        $id = $src['redirect_id'] ?? null;
        if ($type === 'page' && !$this->pageServable((int) $id)) {
            $type = 'none';
            $id = null;
        }
        // A seller that is no longer an approved seller of this module (or none picked): no dead link.
        $seller = $type === SellerRedirects::TYPE ? $this->redirectSeller($id) : null;
        if ($type === SellerRedirects::TYPE && $seller === null) {
            $type = 'none';
            $id = null;
        }
        $out = [
            'redirect_type' => $type,
            'redirect_id' => $id,
            'redirect_slug' => $this->resolveRedirectSlug($type, $id),
            'has_child' => $this->redirectHasChild($type, $id),
            'redirect_url' => $src['redirect_url'] ?? '',
        ];
        if ($type === 'products') {
            $out['redirect_title'] = $this->flattenText($src['redirect_filters']['title'] ?? '');
            $out['redirect_params'] = self::redirectParams($src['redirect_filters'] ?? []);
        }
        if ($seller !== null) {
            // Seller store page = the product listing filtered by this seller (same as the Nearby Stores cards).
            $out['redirect_id'] = $seller['id'];
            $out['redirect_slug'] = $seller['slug'];
            $out['redirect_title'] = $seller['store_name'];
            $out['redirect_params'] = ['seller_id' => (string) $seller['id']];
            $out['redirect_seller'] = $seller;
        }
        return $out;
    }

    /**
     * Links on a seller page stay inside the store: product (its own), category and filtered list = the store's product
     * list (type "products" with seller_id), page = another page of the same store (type "seller_page"). Anything else
     * (brand, seller, url, admin page) is dropped.
     */
    private function sellerRedirectFields(array $src): array
    {
        $type = $src['redirect_type'] ?? 'none';
        $id = is_numeric($src['redirect_id'] ?? null) ? (int) $src['redirect_id'] : 0;
        $none = ['redirect_type' => 'none', 'redirect_id' => null, 'redirect_slug' => '', 'has_child' => false, 'redirect_url' => ''];
        $sellerId = (string) $this->sellerScope;
        if ($type === 'product' && $id > 0) {
            if (!$this->baseQuery()->where('p.id', $id)->exists()) {
                return $none;
            }
            return ['redirect_type' => 'product', 'redirect_id' => $id, 'redirect_slug' => $this->resolveRedirectSlug('product', $id), 'has_child' => false, 'redirect_url' => ''];
        }
        if ($type === 'category' && $id > 0) {
            $name = Category::withoutGlobalScopes()->whereKey($id)->first();
            if (!$name) {
                return $none;
            }
            return ['redirect_type' => 'products', 'redirect_id' => null, 'redirect_slug' => '', 'has_child' => false, 'redirect_url' => '',
                'redirect_title' => (string) $name->name, 'redirect_params' => ['category_id' => (string) $id, 'seller_id' => $sellerId]];
        }
        if ($type === 'products') {
            return ['redirect_type' => 'products', 'redirect_id' => null, 'redirect_slug' => '', 'has_child' => false, 'redirect_url' => '',
                'redirect_title' => $this->flattenText($src['redirect_filters']['title'] ?? ''),
                'redirect_params' => ['seller_id' => $sellerId] + self::redirectParams($src['redirect_filters'] ?? [])];
        }
        if (in_array($type, ['page', 'seller_page'], true) && $id > 0) {
            $page = SellerPage::where('seller_id', $this->sellerScope)->whereKey($id)->first();
            if (!$page || !$page->isOpen()) {
                return $none;
            }
            return ['redirect_type' => 'seller_page', 'redirect_id' => (int) $page->id, 'redirect_slug' => (string) $page->slug,
                'has_child' => false, 'redirect_url' => '', 'redirect_params' => ['seller_id' => $sellerId]];
        }
        return $none;
    }

    /** Categories holding the scoped seller's visible products. */
    private function sellerProductCategoryIds(): array
    {
        return $this->baseQuery()->distinct()->pluck('p.category_id')->map(fn($v) => (int) $v)->all();
    }

    /** sellerProductCategoryIds() plus every ancestor (a parent category of the store's products may be shown too). */
    public function sellerCategoryIds(): array
    {
        if ($this->sellerCategoryIds === null) {
            $parent = DB::table('categories')->pluck('parent_id', 'id')->map(fn($v) => (int) $v)->all();
            $out = [];
            foreach ($this->sellerProductCategoryIds() as $id) {
                for ($n = 0; $id > 0 && !isset($out[$id]) && $n < 20; $n++) {
                    $out[$id] = true;
                    $id = $parent[$id] ?? 0;
                }
            }
            $this->sellerCategoryIds = array_keys($out);
        }
        return $this->sellerCategoryIds;
    }

    /** Approved seller of this module behind a `seller` redirect ({id, name, store_name, slug, logo_url}), or null. */
    private function redirectSeller($id): ?array
    {
        $id = is_numeric($id) ? (int) $id : 0;
        if ($id <= 0) {
            return null;
        }
        if (!array_key_exists($id, $this->sellerCache)) {
            $s = SellerRedirects::approvedQuery($this->moduleId)->whereKey($id)->first();
            $this->sellerCache[$id] = $s ? [
                'id' => (int) $s->id,
                'name' => (string) ($s->getTranslatedAttribute('name', $this->langId) ?? ''),
                'store_name' => (string) ($s->getTranslatedAttribute('store_name', $this->langId) ?? ''),
                'slug' => (string) ($s->slug ?? ''),
                'logo_url' => (string) ($s->logo_url ?? ''),
            ] : null;
        }
        return $this->sellerCache[$id];
    }

    private static function redirectParams($filters): array
    {
        if (!is_array($filters)) {
            return [];
        }
        $csv = function ($value): string {
            $ids = is_array($value) ? $value : explode(',', (string) $value);
            return implode(',', array_values(array_unique(array_filter(array_map('intval', $ids)))));
        };
        $money = fn($v) => ($v === null || $v === '' || (float) $v <= 0) ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $percent = function ($v) {
            if ($v === null || $v === '') {
                return '';
            }
            $n = min(100, (int) round((float) $v));
            return $n > 0 ? (string) $n : '';
        };
        $one = fn($v) => explode(',', $csv($v))[0] ?? '';

        $params = [
            'category_id' => $one($filters['category_id'] ?? ($filters['category_ids'] ?? '')),
            'brand_ids' => $csv($filters['brand_ids'] ?? []),
            'attribute_value_ids' => $csv($filters['attribute_value_ids'] ?? []),
            'min_price' => $money($filters['min_price'] ?? ''),
            'max_price' => $money($filters['max_price'] ?? ''),
            'min_discount_percent' => $percent($filters['min_discount_percent'] ?? ''),
            'max_discount_percent' => $percent($filters['max_discount_percent'] ?? ''),
            'sort' => in_array($filters['sort'] ?? '', self::REDIRECT_SORTS, true) ? $filters['sort'] : '',
        ];
        return array_filter($params, fn($v) => $v !== '' && $v !== null);
    }

    private function pageServable(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        if (!array_key_exists($id, $this->pageServableCache)) {
            $this->pageServableCache[$id] = PageLayout::withoutGlobalScopes()->servable()->whereKey($id)->exists();
        }
        return $this->pageServableCache[$id];
    }

    private function resolveRedirectSlug($type, $id): string
    {
        if (empty($id) || !in_array($type, ['product', 'category', 'page'], true)) {
            return '';
        }
        $id = (int) $id;
        if ($type === 'page') {
            return $this->pageSlugCache[$id] ??= (string) (PageLayout::withoutGlobalScopes()->whereKey($id)->value('slug') ?? '');
        }
        if ($type === 'product') {
            return $this->productSlugCache[$id] ??= (string) (Product::withoutGlobalScopes()->where('id', $id)->value('slug') ?? '');
        }
        return $this->categoryIndex()['slug'][$id] ?? '';
    }

    private function categoryIndex(): array
    {
        if ($this->categoryIndex === null) {
            $index = ['slug' => [], 'hasActiveChild' => []];
            foreach (DB::table('categories')->get(['id', 'parent_id', 'slug', 'status']) as $c) {
                $index['slug'][(int) $c->id] = (string) ($c->slug ?? '');
                if ((int) $c->status === 1 && $c->parent_id) {
                    $index['hasActiveChild'][(int) $c->parent_id] = true;
                }
            }
            $this->categoryIndex = $index;
        }
        return $this->categoryIndex;
    }

    private function redirectHasChild($type, $id): bool
    {
        return $type === 'category' && !empty($id) && isset($this->categoryIndex()['hasActiveChild'][(int) $id]);
    }

    /* ======================================================================================
     * Value helpers
     * ==================================================================================== */

    /** Storage-relative upload paths -> absolute URLs (recursively). Absolute URLs pass through. */
    public static function absolutizeImageUrls($value)
    {
        if (is_array($value)) {
            return array_map([self::class, 'absolutizeImageUrls'], $value);
        }
        if (is_string($value)) {
            foreach (self::IMAGE_PREFIXES as $prefix) {
                if (str_starts_with($value, $prefix)) {
                    return \App\Helpers\MediaStorage::url($value);
                }
            }
        }
        return $value;
    }

    /** Absolute storage URLs -> storage-relative paths (recursively), applied before saving layouts. */
    public static function normalizeImagePaths($value)
    {
        if (is_array($value)) {
            return array_map([self::class, 'normalizeImagePaths'], $value);
        }
        if (is_string($value) && $value !== '') {
            $rel = \App\Helpers\MediaStorage::relativeFromExternalUrl($value);
            if ($rel !== null) {
                foreach (self::IMAGE_PREFIXES as $prefix) {
                    if (str_starts_with($rel, $prefix)) {
                        return $rel;
                    }
                }
            }
            $marker = '/storage/';
            $pos = strpos($value, $marker);
            if ($pos !== false && preg_match('#^https?://#', $value)) {
                $path = substr($value, $pos + strlen($marker));
                foreach (self::IMAGE_PREFIXES as $prefix) {
                    if (str_starts_with($path, $prefix)) {
                        return $path;
                    }
                }
            }
        }
        return $value;
    }

    private function deviceImages($image): array
    {
        if (!is_array($image)) {
            $one = is_string($image) ? $image : '';
            return ['app' => $one, 'tablet' => $one, 'web' => $one];
        }
        $fallback = '';
        foreach (['app', 'web', 'tablet'] as $p) {
            if (!empty($image[$p]) && is_string($image[$p])) {
                $fallback = $image[$p];
                break;
            }
        }
        $out = [];
        foreach (self::PLATFORMS as $p) {
            $own = $image[$p] ?? '';
            $out[$p] = (is_string($own) && $own !== '') ? $own : $fallback;
        }
        return $out;
    }

    private function deviceNums($map, ?array $defaults = null): array
    {
        $num = fn($v) => ($v !== '' && $v !== null && is_numeric($v)) ? (int) $v : null;
        if (!is_array($map)) {
            $one = $num($map);
            if ($one !== null) {
                return ['app' => $one, 'tablet' => $one, 'web' => $one];
            }
            $map = [];
        }
        $out = [];
        foreach (self::PLATFORMS as $p) {
            $out[$p] = $num($map[$p] ?? null) ?? ($defaults[$p] ?? null);
        }
        $fallback = null;
        foreach ($out as $v) {
            if ($v !== null) {
                $fallback = $v;
                break;
            }
        }
        foreach ($out as $p => $v) {
            if ($v === null) {
                $out[$p] = $fallback;
            }
        }
        return $out;
    }

    private function deviceAspects($aspect, ?array $defaults = null): array
    {
        $valid = fn($v) => is_string($v) && str_contains($v, ':') ? $v : null;
        $defaults = $defaults ?? self::IMAGE_ASPECT_DEFAULTS;
        if ($one = $valid($aspect)) {
            return ['app' => $one, 'tablet' => $one, 'web' => $one];
        }
        $aspect = is_array($aspect) ? $aspect : [];
        $out = [];
        foreach (self::PLATFORMS as $p) {
            $out[$p] = $valid($aspect[$p] ?? null) ?? ($defaults[$p] ?? '16:9');
        }
        return $out;
    }

    private function builtForDevice(array $section): bool
    {
        if ($this->device === null) {
            return true;
        }
        $platforms = $section['platforms'] ?? null;
        if (!is_array($platforms) || !array_key_exists($this->device, $platforms)) {
            return true;
        }
        return filter_var($platforms[$this->device], FILTER_VALIDATE_BOOLEAN);
    }

    private function pickCorners($value): array
    {
        if (!is_array($value)) {
            $n = is_numeric($value) ? (float) $value : 0.0;
            return ['top_left' => $n, 'top_right' => $n, 'bottom_left' => $n, 'bottom_right' => $n];
        }
        return [
            'top_left' => (float) ($value['top_left'] ?? 0),
            'top_right' => (float) ($value['top_right'] ?? 0),
            'bottom_left' => (float) ($value['bottom_left'] ?? 0),
            'bottom_right' => (float) ($value['bottom_right'] ?? 0),
        ];
    }

    /** {langId: text} -> request language, then default language, then any non-empty value. */
    public function flattenText($value, bool $anyLanguage = true): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (!is_array($value)) {
            return '';
        }
        if (!empty($value[$this->langId])) {
            return (string) $value[$this->langId];
        }
        if (!empty($value[$this->defaultLangId])) {
            return (string) $value[$this->defaultLangId];
        }
        if (!$anyLanguage) {
            return '';
        }
        foreach ($value as $text) {
            if (!empty($text) && is_string($text)) {
                return $text;
            }
        }
        return '';
    }

    /* ======================================================================================
     * Legacy GET /customer/shop (app builds released before the Home Builder)
     * ==================================================================================== */

    /**
     * Old shop payload derived from the live layout: banner sliders -> sliders, banner grids and title
     * images -> offers (position from where they sit), product sliders -> sections, and the
     * category/brand/seller/country sections -> the is_*_section_in_homepage flags + lists.
     */
    public function legacyShop(): array
    {
        $this->sectionWindow(0, null);
        $home = $this->resolveHome(null);
        $sections = $home['layout']['sections'] ?? [];

        $sliders = [];
        $offers = [];
        $legacySections = [];
        $flags = ['category' => 0, 'brand' => 0, 'seller' => 0, 'country' => 0];
        $lists = [];
        $position = 'top';
        $lastSectionId = null;
        $sliderSeen = false;

        foreach ($sections as $section) {
            foreach ($section['blocks'] ?? [] as $block) {
                $type = $block['type'] ?? '';
                if ($type === 'banner_slider') {
                    foreach ($block['items'] ?? [] as $i => $item) {
                        $sliders[] = $this->legacyBanner($item, 'slider', count($sliders) + 1);
                    }
                    $sliderSeen = true;
                    $position = 'below_slider';
                    $lastSectionId = null;
                } elseif ($type === 'grid_banner' || $type === 'title_image') {
                    $items = $type === 'grid_banner' ? ($block['items'] ?? []) : [array_merge(['images' => $block['images'] ?? []], $block)];
                    foreach ($items as $item) {
                        $offer = $this->legacyBanner($item, 'offer', count($offers) + 1);
                        $offer['position'] = $lastSectionId ? 'below_section' : $position;
                        $offer['section_position'] = $lastSectionId ? (string) $lastSectionId : '0';
                        $offers[] = $offer;
                    }
                } elseif ($type === 'product_slider') {
                    $id = (int) ($block['legacy_section_id'] ?? 0) ?: abs(crc32((string) ($block['id'] ?? ''))) % 1000000 + 1000000;
                    $cfg = $block['config'] ?? [];
                    $legacySections[] = [
                        'id' => $id,
                        'module_id' => $this->moduleId,
                        'title' => $cfg['section_title'] ?? '',
                        'short_description' => $cfg['section_subtitle'] ?? '',
                        'position' => $sliderSeen ? $position : 'top',
                        'style_app' => ($block['layout'] ?? '') === 'grid' ? 'style_2' : (($block['layout'] ?? '') === 'list' ? 'style_3' : 'style_1'),
                        'style_web' => ($block['layout'] ?? '') === 'grid' ? 'style_2' : (($block['layout'] ?? '') === 'list' ? 'style_3' : 'style_1'),
                        'background_color_for_light_theme' => $cfg['background_color'] ?? '',
                        'background_color_for_dark_theme' => '',
                        'product_type' => self::legacyProductType($cfg['data_source'] ?? 'manual'),
                        'products' => $block['products'] ?? [],
                    ];
                    $lastSectionId = $id;
                } elseif (in_array($type, ['category_section', 'brand_section', 'seller_section', 'country_section'], true)) {
                    $key = str_replace('_section', '', $type);
                    $flags[$key] = 1;
                    $lists[$key === 'category' ? 'categories' : ($key === 'country' ? 'countries' : $key . 's')] =
                        $block[$key === 'category' ? 'categories' : ($key === 'country' ? 'countries' : $key . 's')] ?? [];
                    $position = match ($key) {
                        'category' => 'below_category',
                        'seller' => 'below_shop_by_seller',
                        'country' => 'below_shop_by_country_of_origin',
                        default => 'custom_below_shop_by_brands',
                    };
                    $lastSectionId = null;
                }
            }
        }

        $out = [
            'sliders' => $sliders,
            'offers' => $offers,
            'sections' => $legacySections,
            'is_category_section_in_homepage' => $flags['category'],
            'is_brand_section_in_homepage' => $flags['brand'],
            'is_seller_section_in_homepage' => $flags['seller'],
            'is_country_section_in_homepage' => $flags['country'],
        ];
        return array_merge($out, $lists);
    }

    private static function legacyProductType(string $source): string
    {
        return match ($source) {
            'new_arrivals' => 'new_added_products',
            'discounted' => 'products_on_sale',
            'top_selling' => 'most_selling_products',
            'recently_visited' => 'recently_visited_products',
            'manual' => 'custom_products',
            default => 'all_products',
        };
    }

    private function legacyBanner(array $item, string $kind, int $n): array
    {
        $type = match ($item['redirect_type'] ?? 'none') {
            'category' => 'category',
            'product' => 'product',
            'url' => $kind === 'slider' ? 'slider_url' : 'offer_url',
            default => 'default',
        };
        $image = $item['images']['app'] ?? ($item['images']['web'] ?? '');
        $row = [
            'id' => $n,
            'module_id' => $this->moduleId,
            'type' => $type,
            'type_id' => in_array($type, ['category', 'product'], true) ? (int) ($item['redirect_id'] ?? 0) : 0,
            'image_url' => $image,
            'type_slug' => $item['redirect_slug'] ?? '',
            'type_name' => '',
        ];
        if ($type === 'category') {
            // Apps <= 4.0.2 read category_data.has_child when a category banner is tapped.
            $cat = $row['type_id'] ? Category::withoutGlobalScopes()->find($row['type_id']) : null;
            $row['type_name'] = (string) ($cat->name ?? '');
            $row['category_data'] = $cat ? [
                'id' => (int) $cat->id,
                'name' => (string) $cat->name,
                'slug' => (string) ($cat->slug ?? ''),
                'has_child' => $this->redirectHasChild('category', $cat->id),
            ] : (object) [];
        }
        $row[$kind === 'slider' ? 'slider_url' : 'offer_url'] = $type === 'slider_url' || $type === 'offer_url' ? ($item['redirect_url'] ?? '') : null;
        return $row;
    }

    /**
     * The block a legacy section id / builder block id points at in the module's live layout
     * (used by customer/products?section_id= "view all").
     */
    public function findProductBlockConfig($sectionId): ?array
    {
        foreach ($this->productBlockTrees() as $tree) {
            foreach ((array) ($tree['sections'] ?? []) as $section) {
                foreach ((array) ($section['blocks'] ?? []) as $block) {
                    if (($block['type'] ?? '') === 'product_tabs') {
                        // "View all" of one tab: section_id = the tab (item) id; tab config over block config.
                        foreach ((array) ($block['items'] ?? []) as $item) {
                            if (is_array($item) && (string) ($item['id'] ?? '') !== '' && (string) $sectionId === (string) $item['id']) {
                                $tabCfg = is_array($item['config'] ?? null) ? $item['config'] : [];
                                return array_merge((array) ($block['config'] ?? []), array_filter($tabCfg, fn($v) => $v !== null && $v !== ''));
                            }
                        }
                        continue;
                    }
                    if (($block['type'] ?? '') !== 'product_slider') {
                        continue;
                    }
                    $cfg = (array) ($block['config'] ?? []);
                    $legacyId = (int) ($cfg['legacy_section_id'] ?? 0);
                    $crcId = abs(crc32((string) ($block['id'] ?? ''))) % 1000000 + 1000000;
                    if ((string) $sectionId === (string) ($block['id'] ?? '') || ($legacyId && (int) $sectionId === $legacyId) || (int) $sectionId === $crcId) {
                        return $cfg;
                    }
                }
            }
        }
        return null;
    }

    /** Published section trees to search for a product block: the store's open pages (forSeller), else the live home layout. */
    private function productBlockTrees(): array
    {
        if ($this->sellerScope !== null) {
            $pages = SellerPage::where('seller_id', $this->sellerScope)->get()->keyBy('id');
            [$live] = SellerPage::pickLive($this->sellerScope, null, $pages);
            // Copied pages share block ids, so the store page showing now is searched first.
            return $pages->filter(fn(SellerPage $p) => $p->isOpen())
                ->sortBy(fn(SellerPage $p) => [$live && $p->id === $live->id ? 0 : 1, $p->id])
                ->pluck('published_json')->all();
        }
        [$layout] = self::pickLayout($this->moduleId);
        if (!$layout) {
            return [];
        }
        return array_merge([$layout->published_json], array_values((array) ($layout->category_layouts_published ?? [])));
    }
}
