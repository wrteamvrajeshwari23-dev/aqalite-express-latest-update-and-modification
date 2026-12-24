<?php

namespace App\Support\HomeBuilder;

/**
 * Builds Home Builder layout JSON server-side (default themes, legacy-content migration).
 *
 * Shapes mirror resources/js/views/HomeBuilder/homeBuilderHelpers.js (emptyConfig / newSection /
 * newBlock / newBlockConfig / newBannerItem) so a layout produced here opens in the editor exactly
 * like one created there.
 */
class LayoutFactory
{
    public const IMAGE_ASPECT_DEFAULTS = ['app' => '16:9', 'tablet' => '16:9', 'web' => '3:1'];

    public static function image(string $app = '', ?string $web = null, ?string $tablet = null): array
    {
        return ['app' => $app, 'web' => $web ?? $app, 'tablet' => $tablet ?? $app];
    }

    public static function numMap($app, $web, $tablet): array
    {
        return ['app' => $app, 'web' => $web, 'tablet' => $tablet];
    }

    public static function corners($v = 0): array
    {
        return ['top_left' => $v, 'top_right' => $v, 'bottom_left' => $v, 'bottom_right' => $v];
    }

    public static function emptyConfig(): array
    {
        return [
            'sections'             => [],
            'background_theme'     => 'color',
            'background_color'     => '#FFFFFF',
            'background_image_url' => self::image(),
            'text_color'           => '#000000',
            'background_color_dark' => '',
            'background_fill'      => 'solid',
            'background_gradient'  => HeaderGradient::defaultGradient(),
            'background_gradient_dark' => null,
            'text_color_dark'      => '',
            'header_icon_url'      => '',
            'search_suggestions'   => [],
        ] + ModuleButtonColors::blank();
    }

    public static function redirectFilters(): array
    {
        return [
            'title' => [], 'category_id' => '', 'brand_ids' => [], 'attribute_value_ids' => [],
            'min_price' => '', 'max_price' => '', 'min_discount_percent' => '', 'max_discount_percent' => '', 'sort' => '',
        ];
    }

    public static function blockConfig(array $overrides = []): array
    {
        return array_replace([
            'data_source' => 'manual', 'limit' => 10,
            'category_ids' => [], 'category_id' => '', 'slider_category_ids' => [], 'shuffle_products' => false,
            'brand_ids' => [], 'manual_product_ids' => [],
            'filter_type' => 'none', 'filter_mode' => 'include', 'filter_category_ids' => [], 'filter_brand_ids' => [],
            'variant' => 'default', 'section_title' => [], 'section_subtitle' => [], 'text_align' => 'left',
            'text_color' => '', 'item_text_color' => '', 'background_color' => '', 'background_image' => self::image(),
            'image_aspect' => self::IMAGE_ASPECT_DEFAULTS, 'bg_image_aspect' => self::IMAGE_ASPECT_DEFAULTS,
            'grid_columns' => self::numMap(2, 4, 3), 'item_width' => '100%', 'preview_item_count' => 5,
            'auto_scroll' => true, 'speed_ms' => 3000, 'infinite_loop' => true, 'center_focus' => false,
            'indicator' => 'dots', 'carousel_style' => 'full_width', 'block_padding' => 0, 'block_radius' => 0,
            'grid_gap' => self::numMap(8, 8, 8), 'grid_layout_type' => 'grid', 'grid_rows' => self::numMap(1, 1, 1), 'tile_radius' => 6,
            'category_gap' => self::numMap(8, 8, 8), 'category_radius' => self::numMap(12, 12, 12),
            'brand_gap' => self::numMap(8, 8, 8), 'brand_radius' => self::numMap(8, 8, 8),
            'product_grid_gap' => self::numMap(8, 8, 8), 'product_card_radius' => 0,
            'tab_style' => 'icon_top', 'tab_image_aspect' => self::numMap('1:1', '1:1', '1:1'),
            'active_indicator' => 'underline', 'active_bg_style' => 'solid', 'active_tab_color' => '', 'active_tab_color_2' => '',
            'active_outline_color' => '', 'active_bg_image' => self::image(), 'active_bg_image_aspect' => self::numMap('1:1', '1:1', '1:1'),
            'tab_text_color' => '', 'active_tab_text_color' => '', 'tab_animation' => 'fade',
            'show_name' => true, 'show_distance' => true,
            'redirect_type' => 'none', 'redirect_id' => '', 'redirect_url' => '', 'redirect_filters' => self::redirectFilters(),
        ], $overrides);
    }

    public static function bannerItem(string $image, string $redirectType = 'none', $redirectId = '', string $redirectUrl = '', ?string $webImage = null): array
    {
        return [
            'image' => self::image($image, $webImage),
            'redirect_type' => $redirectType,
            'redirect_id' => $redirectId === '' || $redirectId === null ? '' : (string) $redirectId,
            'redirect_url' => $redirectUrl,
            'redirect_filters' => self::redirectFilters(),
        ];
    }

    /**
     * One section holding one block of the same type (the editor's invariant).
     *
     * @param array $config overrides on top of blockConfig()
     * @param array $items  banner items / tabs
     */
    public static function section(string $type, array $config = [], array $items = [], array $extra = []): array
    {
        $uid = substr(bin2hex(random_bytes(6)), 0, 10);
        $block = [
            'id' => 'blk-' . $uid,
            'type' => $type,
            'layout' => $extra['layout'] ?? 'horizontal',
            'image' => $extra['image'] ?? self::image(),
            'config' => self::blockConfig($config),
            'items' => $items,
        ];
        return [
            'id' => 'sec-' . $uid,
            'type' => $type,
            'active' => true,
            'margin_top' => $extra['margin_top'] ?? 0,
            'margin_bottom' => $extra['margin_bottom'] ?? 12,
            'border_radius' => self::corners(0),
            'border_radius_custom' => false,
            'platforms' => ['app' => true, 'tablet' => true, 'web' => true],
            'blocks' => [$block],
        ];
    }

    /** {langId: text} for the given language ids (all get the same English text). */
    public static function text(string $text, array $languageIds): array
    {
        $out = [];
        foreach ($languageIds as $id) {
            $out[(string) $id] = $text;
        }
        return $out;
    }

    /**
     * The decent out-of-the-box home page for a module (fresh installs and modules without
     * legacy content). Every list is automatic, so it works before any data exists.
     */
    public static function defaultTheme(array $languageIds): array
    {
        $t = fn(string $s) => self::text($s, $languageIds);
        $config = self::emptyConfig();
        $config['sections'] = [
            self::section('category_section', [
                'variant' => 'with_title', 'section_title' => $t('Shop by Category'), 'limit' => 12,
                'grid_columns' => self::numMap(4, 8, 6),
            ], [], ['layout' => 'circular', 'margin_top' => 8]),
            self::section('product_slider', [
                'variant' => 'with_title', 'section_title' => $t('New Arrivals'), 'data_source' => 'new_arrivals', 'limit' => 12,
            ]),
            self::section('product_slider', [
                'variant' => 'with_color', 'section_title' => $t('Deals of the Day'), 'data_source' => 'discounted', 'limit' => 12,
                'background_color' => '#FFF4E5', 'text_color' => '#1F2937',
            ], [], ['margin_bottom' => 16]),
            self::section('seller_section', [
                'variant' => 'with_title', 'section_title' => $t('Stores Near You'), 'limit' => 10,
            ]),
            self::section('product_slider', [
                'variant' => 'with_title', 'section_title' => $t('Best Sellers'), 'data_source' => 'top_selling', 'limit' => 8,
                'grid_columns' => self::numMap(2, 4, 3),
            ], [], ['layout' => 'grid']),
            self::section('brand_section', [
                'variant' => 'with_title', 'section_title' => $t('Popular Brands'), 'limit' => 12,
            ], [], ['layout' => 'horizontal']),
            self::section('product_slider', [
                'variant' => 'with_title', 'section_title' => $t('Recently Viewed'), 'data_source' => 'recently_visited', 'limit' => 10,
            ]),
        ];
        return $config;
    }
}
