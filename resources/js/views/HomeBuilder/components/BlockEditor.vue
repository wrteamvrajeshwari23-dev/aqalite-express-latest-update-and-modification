<template>
    <div class="hb-block-editor">

        <!-- ============ BANNER SLIDER ============ -->
        <template v-if="block.type === 'banner_slider'">
            <HbGroup :title="__('banners')" :count="block.items.length">
                <template #action><span class="hb-muted-note">{{ __('drag_to_reorder') }}</span></template>
                <BannerList :items="block.items" :all-products="allProducts" :all-categories="allCategories"
                    :all-brands="allBrands" :all-pages="allPages" :all-sellers="allSellers" :languages="languages" :active-lang="activeLang" />
            </HbGroup>

            <HbGroup :title="__('slider')">
                <label class="hb-lbl">{{ __('carousel_style') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('carousel_style_hint')" /></label>
                <ChoiceChips v-model="cfg.carousel_style" :options="carouselStyleChips" />
                <div class="hb-two mt-3">
                    <div>
                        <label class="hb-lbl">{{ __('indicator') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('indicator_hint')" /></label>
                        <ChoiceChips v-model="cfg.indicator" :options="indicatorOptions.map(o => ({ value: o.id, label: o.name }))" />
                    </div>
                    <div>
                        <label class="hb-lbl">{{ __('infinite_loop') }}</label>
                        <label class="hb-switch-box form-switch">
                            <span>{{ __('loop_back_to_first') }}</span>
                            <input class="form-check-input" type="checkbox" role="switch" v-model="cfg.infinite_loop">
                        </label>
                    </div>
                </div>
                <div class="hb-autoscroll" :class="{ 'is-off': !cfg.auto_scroll }">
                    <label class="hb-autoscroll-toggle form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" v-model="cfg.auto_scroll">
                        <span>{{ __('auto_scroll') }}</span>
                    </label>
                    <input type="range" class="form-range hb-autoscroll-range" min="1" max="8" step="0.5"
                        :disabled="!cfg.auto_scroll" :value="speedSec" @input="speedSec = $event.target.value">
                    <NumberStepper class="hb-autoscroll-num" :min="1" :max="8" :step="0.5" :suffix="__('sec', 'sec')"
                        :disabled="!cfg.auto_scroll" v-model="speedSec" />
                </div>
            </HbGroup>

            <HbGroup :title="__('image_ratio')" :hint="__('image_ratio_hint')">
                <template #action>
                    <button type="button" class="hb-link" @click="sameRatioForAll">{{ __('use_same_for_all') }}</button>
                </template>
                <PlatformAspectInput :model-value="cfg.image_aspect" @update:model-value="cfg.image_aspect = $event" />
            </HbGroup>
        </template>

        <!-- ============ GRID BANNER ============ -->
        <template v-else-if="block.type === 'grid_banner'">
            <HbGroup :title="__('banners')" :count="block.items.length">
                <template #action><span class="hb-muted-note">{{ __('drag_to_reorder') }}</span></template>
                <BannerList :items="block.items" :all-products="allProducts" :all-categories="allCategories"
                    :all-brands="allBrands" :all-pages="allPages" :all-sellers="allSellers" :languages="languages" :active-lang="activeLang" />
            </HbGroup>

            <HbGroup :title="__('layout')">
                <label class="hb-lbl">{{ __('layout_type') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('grid_layout_type_hint')" /></label>
                <ChoiceChips v-model="cfg.grid_layout_type" :options="[{ value: 'grid', label: __('grid') }, { value: 'scroll', label: __('horizontal_scroll') }]" />
                <PlatformTriInput class="mt-3" :label="__('columns')" :hint="__('columns_hint')" :min="1" :max="8" suffix=""
                    :model-value="cfg.grid_columns" @update:model-value="cfg.grid_columns = $event" />
                <PlatformTriInput v-if="cfg.grid_layout_type === 'scroll'" class="mt-3" :label="__('rows')" :hint="__('rows_hint')" :min="1" :max="12" suffix=""
                    :model-value="cfg.grid_rows" @update:model-value="cfg.grid_rows = $event" />
                <PlatformTriInput class="mt-3" :label="__('gap')" :hint="__('gap_hint')" :max="60"
                    :model-value="cfg.grid_gap" @update:model-value="cfg.grid_gap = $event" />
                <div class="d-flex align-items-center justify-content-between mt-3 mb-1">
                    <label class="hb-lbl mb-0">{{ __('image_ratio') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('image_ratio_hint')" /></label>
                    <button type="button" class="hb-link" @click="sameRatioForAll">{{ __('use_same_for_all') }}</button>
                </div>
                <PlatformAspectInput :model-value="cfg.image_aspect" @update:model-value="cfg.image_aspect = $event" />
                <div class="hb-two mt-3">
                    <NumberStepper :label="__('tile_radius')" :min="0" :max="50" v-model="cfg.tile_radius" />
                    <NumberStepper :label="__('inner_padding')" :min="0" :max="100" v-model="cfg.block_padding" />
                </div>
            </HbGroup>

            <HbGroup :title="__('title_and_background')">
                <TitleStyleFields :cfg="cfg" :variant-options="variantOptions" :has-title="hasTitleField"
                    :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>

        <!-- ============ CATEGORY SECTION ============ -->
        <template v-else-if="block.type === 'category_section'">
            <HbGroup :title="__('categories')">
                <label class="hb-lbl">{{ __('select_categories') }}</label>
                <AppSelect size="sm" multiple :model-value="cfg.category_ids"
                    @update:model-value="cfg.category_ids = $event"
                    :options="categoryOptions" :placeholder="__('select_categories')" />
                <small class="hb-hint mt-1">{{ __('leave_empty_to_show_automatically') }}</small>
                <div class="hb-two mt-3">
                    <NumberStepper :label="__('limit')" :min="1" :max="30" suffix="" v-model="cfg.limit" />
                </div>
            </HbGroup>

            <HbGroup :title="__('layout')">
                <ChoiceChips v-model="block.layout" :options="toChips(layoutOptions)" />
                <PlatformTriInput v-if="block.layout === 'grid'" class="mt-3" :label="__('columns')" :hint="__('columns_hint')" :min="1" :max="8" suffix=""
                    :model-value="cfg.grid_columns" @update:model-value="cfg.grid_columns = $event" />
                <PlatformTriInput class="mt-3" :label="__('gap')" :hint="__('gap_hint')" :max="60"
                    :model-value="cfg.category_gap" @update:model-value="cfg.category_gap = $event" />
                <PlatformTriInput v-if="block.layout !== 'circular'" class="mt-3" :label="__('radius')" :hint="__('radius_hint')" :max="50"
                    :model-value="cfg.category_radius" @update:model-value="cfg.category_radius = $event" />
                <div class="mt-3">
                    <label class="hb-lbl">{{ __('name_text_color') }}</label>
                    <ColorInput :model-value="cfg.item_text_color" @update:model-value="cfg.item_text_color = $event" />
                    <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                    <ColorInput :model-value="cfg.item_text_color_dark" @update:model-value="cfg.item_text_color_dark = $event" />
                </div>
            </HbGroup>

            <HbGroup :title="__('title_and_background')">
                <TitleStyleFields :cfg="cfg" :variant-options="variantOptions" :has-title="hasTitleField"
                    :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>

        <!-- ============ PRODUCT SLIDER ============ -->
        <template v-else-if="block.type === 'product_slider'">
            <HbGroup :title="__('products')">
                <div class="hb-two">
                    <div>
                        <label class="hb-lbl">{{ __('data_source') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('data_source_hint')" /></label>
                        <AppSelect size="sm" v-model="cfg.data_source" :options="data_sourceOptions" :searchable="false" />
                    </div>
                    <div>
                        <label class="hb-lbl">{{ __('limit') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('limit_hint')" /></label>
                        <NumberStepper :min="1" :max="50" suffix="" v-model="cfg.limit" />
                    </div>
                </div>
                <div class="mt-3" v-if="cfg.data_source === 'manual'">
                    <label class="hb-lbl">{{ __('select_products') }}</label>
                    <AppSelect size="sm" multiple :model-value="cfg.manual_product_ids"
                        @update:model-value="cfg.manual_product_ids = $event"
                        :options="allProducts" :placeholder="__('select_products')" />
                </div>
                <div class="mt-3" v-if="cfg.data_source === 'category'">
                    <label class="hb-lbl">{{ __('categories') }}</label>
                    <AppSelect size="sm" multiple :model-value="cfg.slider_category_ids"
                        @update:model-value="cfg.slider_category_ids = $event"
                        :options="categoryOptions" :placeholder="__('select_categories')" />
                </div>
                <div class="mt-3" v-if="cfg.data_source === 'brand'">
                    <label class="hb-lbl">{{ __('brands') }}</label>
                    <AppSelect size="sm" multiple :model-value="cfg.brand_ids"
                        @update:model-value="cfg.brand_ids = $event"
                        :options="allBrands" :placeholder="__('select_brands')" />
                </div>
                <!-- An ordering-only source draws from the whole catalogue: this scopes it to part of it, or keeps that part out. -->
                <template v-if="isDynamicSource">
                    <div class="hb-two mt-3">
                        <div>
                            <label class="hb-lbl">{{ __('filter_products') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('filter_products_hint')" /></label>
                            <AppSelect size="sm" :model-value="cfg.filter_type"
                                @update:model-value="setFilterType($event)"
                                :options="filterTypeOptions" :searchable="false" :allow-empty="false" />
                        </div>
                        <div v-if="cfg.filter_type !== 'none'">
                            <label class="hb-lbl">{{ __('filter_mode') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('filter_mode_hint')" /></label>
                            <ChoiceChips v-model="cfg.filter_mode" :options="toChips(filterModeOptions)" />
                        </div>
                    </div>
                    <div class="mt-2" v-if="cfg.filter_type === 'category'">
                        <label class="hb-lbl">{{ __('categories') }}</label>
                        <AppSelect size="sm" multiple :model-value="cfg.filter_category_ids"
                            @update:model-value="cfg.filter_category_ids = $event"
                            :options="categoryOptions" :placeholder="__('select_categories')" />
                    </div>
                    <div class="mt-2" v-if="cfg.filter_type === 'brand'">
                        <label class="hb-lbl">{{ __('brands') }}</label>
                        <AppSelect size="sm" multiple :model-value="cfg.filter_brand_ids"
                            @update:model-value="cfg.filter_brand_ids = $event"
                            :options="allBrands" :placeholder="__('select_brands')" />
                    </div>
                </template>
                <label class="hb-switch-box form-switch mt-3">
                    <span class="d-inline-flex align-items-center gap-1">{{ __('shuffle_products') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('shuffle_products_hint')" /></span>
                    <input class="form-check-input" type="checkbox" role="switch"
                        :checked="cfg.shuffle_products === true" @change="cfg.shuffle_products = $event.target.checked">
                </label>
            </HbGroup>

            <HbGroup :title="__('layout')">
                <ChoiceChips v-model="block.layout" :options="toChips(layoutOptions2)" />
                <PlatformTriInput v-if="block.layout === 'grid'" class="mt-3" :label="__('columns')" :hint="__('columns_hint')" :min="1" :max="8" suffix=""
                    :model-value="cfg.grid_columns" @update:model-value="cfg.grid_columns = $event" />
                <PlatformTriInput class="mt-3" :label="__('card_gap')" :hint="__('card_gap_hint')" :min="0" :max="60"
                    :model-value="cfg.product_grid_gap" @update:model-value="cfg.product_grid_gap = $event" />
                <div class="hb-two mt-3">
                    <NumberStepper :label="__('card_radius')" :min="0" :max="50" v-model="cfg.product_card_radius" />
                    <NumberStepper :label="__('inner_padding')" :min="0" :max="100" v-model="cfg.block_padding" />
                </div>
            </HbGroup>

            <HbGroup :title="__('title_and_background')">
                <TitleStyleFields :cfg="cfg" :variant-options="variantOptions" :has-title="hasTitleField" subtitle
                    bg-ratio-key="image_aspect" :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>

        <!-- ============ PRODUCT TABS ============
             The block owns the look and a default limit; each tab owns its title, icon and data source. -->
        <template v-else-if="block.type === 'product_tabs'">
            <HbGroup :title="__('tabs')" :count="block.items.length + ' / ' + tabsMax">
                <TabItemRow v-for="(tab, i) in block.items" :key="tab.id || i" :item="tab" :index="i"
                    :count="block.items.length" :inherited-limit="Number(cfg.limit) || 10"
                    :data-source-options="data_sourceOptions" :languages="languages" :active-lang="activeLang"
                    :all-products="allProducts" :all-categories="categoryOptions" :all-brands="allBrands"
                    @remove="removeItem(i)" @move-up="moveItem(i, -1)" @move-down="moveItem(i, 1)" />
                <p v-if="!block.items.length" class="hb-hint mb-2">{{ __('no_tabs_added') }}</p>
                <button type="button" class="hb-add-row" :disabled="block.items.length >= tabsMax" @click="addTab">
                    <Plus :size="15" /> {{ __('add_tab') }}
                </button>
            </HbGroup>

            <HbGroup :title="__('products')">
                <div class="hb-two">
                    <div>
                        <label class="hb-lbl">{{ __('products_per_tab') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('products_per_tab_hint')" /></label>
                        <NumberStepper :min="1" :max="tabLimitMax" suffix="" v-model="cfg.limit" />
                    </div>
                </div>
                <label class="hb-lbl mt-3">{{ __('layout') }}</label>
                <ChoiceChips v-model="block.layout" :options="toChips(layoutOptions2)" />
                <PlatformTriInput v-if="block.layout === 'grid'" class="mt-3" :label="__('columns')" :hint="__('columns_hint')" :min="1" :max="8" suffix=""
                    :model-value="cfg.grid_columns" @update:model-value="cfg.grid_columns = $event" />
                <PlatformTriInput class="mt-3" :label="__('card_gap')" :hint="__('card_gap_hint')" :min="0" :max="60"
                    :model-value="cfg.product_grid_gap" @update:model-value="cfg.product_grid_gap = $event" />
                <div class="hb-two mt-3">
                    <NumberStepper :label="__('card_radius')" :min="0" :max="50" v-model="cfg.product_card_radius" />
                    <NumberStepper :label="__('inner_padding')" :min="0" :max="100" v-model="cfg.block_padding" />
                </div>
            </HbGroup>

            <HbGroup :title="__('tab_style')" :hint="__('tab_style_hint')">
                <div class="hb-two">
                    <div>
                        <label class="hb-lbl">{{ __('tab_style') }}</label>
                        <ChoiceChips v-model="cfg.tab_style" :options="toChips(tabStyleOptions)" />
                    </div>
                    <div>
                        <label class="hb-lbl">{{ __('tab_animation') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('tab_animation_hint')" /></label>
                        <AppSelect size="sm" v-model="cfg.tab_animation" :options="tabAnimationOptions" :searchable="false" :allow-empty="false" />
                    </div>
                </div>
                <div class="hb-two mt-3">
                    <div>
                        <label class="hb-lbl">{{ __('active_tab_style') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('active_tab_style_hint')" /></label>
                        <AppSelect size="sm" :model-value="cfg.active_indicator" @update:model-value="setActiveIndicator" :options="activeIndicatorOptions" :searchable="false" :allow-empty="false" />
                    </div>
                    <div v-if="activeTabHasBackground">
                        <label class="hb-lbl">{{ __('active_background') }}</label>
                        <AppSelect size="sm" v-model="cfg.active_bg_style" :options="activeBgOptions" :searchable="false" :allow-empty="false" />
                    </div>
                </div>
                <div class="hb-colors mt-3">
                    <div v-if="!(activeTabHasBackground && cfg.active_bg_style === 'image')">
                        <label class="hb-lbl">{{ __('active_tab_color') }}</label>
                        <ColorInput :model-value="cfg.active_tab_color" @update:model-value="cfg.active_tab_color = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.active_tab_color_dark" @update:model-value="cfg.active_tab_color_dark = $event" />
                    </div>
                    <div v-if="activeTabHasBackground && cfg.active_bg_style === 'gradient'">
                        <label class="hb-lbl">{{ __('gradient_end_color') }}</label>
                        <ColorInput :model-value="cfg.active_tab_color_2" @update:model-value="cfg.active_tab_color_2 = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.active_tab_color_2_dark" @update:model-value="cfg.active_tab_color_2_dark = $event" />
                    </div>
                    <div v-if="cfg.active_indicator === 'outline'">
                        <label class="hb-lbl">{{ __('outline_color') }}</label>
                        <ColorInput :model-value="cfg.active_outline_color" @update:model-value="cfg.active_outline_color = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.active_outline_color_dark" @update:model-value="cfg.active_outline_color_dark = $event" />
                    </div>
                    <div>
                        <label class="hb-lbl">{{ __('tab_text_color') }}</label>
                        <ColorInput :model-value="cfg.tab_text_color" @update:model-value="cfg.tab_text_color = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.tab_text_color_dark" @update:model-value="cfg.tab_text_color_dark = $event" />
                    </div>
                    <div v-if="activeTabIsPainted">
                        <label class="hb-lbl">{{ __('active_tab_text_color') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('active_tab_text_color_hint')" /></label>
                        <ColorInput :model-value="cfg.active_tab_text_color" @update:model-value="cfg.active_tab_text_color = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.active_tab_text_color_dark" @update:model-value="cfg.active_tab_text_color_dark = $event" />
                    </div>
                </div>
                <template v-if="activeTabHasBackground && cfg.active_bg_style === 'image'">
                    <label class="hb-lbl mt-3">{{ __('active_tab_image') }}</label>
                    <div class="hb-uploads">
                        <HbImageUpload :label="__('app')" :model-value="cfg.active_bg_image.app" @update:model-value="cfg.active_bg_image.app = $event" />
                        <HbImageUpload :label="__('tablet')" :model-value="cfg.active_bg_image.tablet" @update:model-value="cfg.active_bg_image.tablet = $event" />
                        <HbImageUpload :label="__('web')" :model-value="cfg.active_bg_image.web" @update:model-value="cfg.active_bg_image.web = $event" />
                    </div>
                    <PlatformAspectInput class="mt-2" :label="__('active_tab_image_ratio')" :hint="__('active_tab_image_ratio_hint')"
                        :model-value="cfg.active_bg_image_aspect" @update:model-value="cfg.active_bg_image_aspect = $event" />
                </template>
                <PlatformAspectInput v-if="cfg.tab_style === 'icon_top'" class="mt-3" :label="__('tab_icon_ratio')" :hint="__('tab_icon_ratio_hint')"
                    :model-value="cfg.tab_image_aspect" @update:model-value="cfg.tab_image_aspect = $event" />
            </HbGroup>

            <HbGroup :title="__('title_and_background')">
                <TitleStyleFields :cfg="cfg" :variant-options="variantOptions" :has-title="hasTitleField"
                    bg-ratio-key="image_aspect" :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>

        <!-- ============ BRAND SECTION ============ -->
        <template v-else-if="block.type === 'brand_section'">
            <HbGroup :title="__('brands')">
                <label class="hb-lbl">{{ __('select_brands') }}</label>
                <AppSelect size="sm" multiple :model-value="cfg.brand_ids"
                    @update:model-value="cfg.brand_ids = $event"
                    :options="allBrands" :placeholder="__('select_brands')" />
                <small class="hb-hint mt-1">{{ __('leave_empty_to_show_automatically') }}</small>
                <p v-if="!allBrands.length" class="hb-hint mb-0">{{ __('no_brands_found') }}</p>
                <div class="hb-two mt-3">
                    <NumberStepper :label="__('limit')" :min="1" :max="30" suffix="" v-model="cfg.limit" />
                </div>
            </HbGroup>

            <HbGroup :title="__('layout')">
                <ChoiceChips v-model="block.layout" :options="toChips(layoutOptions3)" />
                <PlatformTriInput v-if="block.layout === 'grid'" class="mt-3" :label="__('columns')" :hint="__('columns_hint')" :min="1" :max="8" suffix=""
                    :model-value="cfg.grid_columns" @update:model-value="cfg.grid_columns = $event" />
                <PlatformTriInput class="mt-3" :label="__('gap')" :hint="__('gap_hint')" :max="60"
                    :model-value="cfg.brand_gap" @update:model-value="cfg.brand_gap = $event" />
                <PlatformTriInput v-if="block.layout !== 'circular'" class="mt-3" :label="__('radius')" :hint="__('radius_hint')" :max="50"
                    :model-value="cfg.brand_radius" @update:model-value="cfg.brand_radius = $event" />
                <div class="hb-two mt-3">
                    <div>
                        <label class="hb-lbl">{{ __('show_brand_name') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('show_brand_name_hint')" /></label>
                        <label class="hb-switch-box form-switch">
                            <span>{{ cfg.show_name ? __('on') : __('off') }}</span>
                            <input class="form-check-input" type="checkbox" role="switch" v-model="cfg.show_name">
                        </label>
                    </div>
                    <div v-if="cfg.show_name">
                        <label class="hb-lbl">{{ __('name_text_color') }}</label>
                        <ColorInput :model-value="cfg.item_text_color" @update:model-value="cfg.item_text_color = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.item_text_color_dark" @update:model-value="cfg.item_text_color_dark = $event" />
                    </div>
                </div>
            </HbGroup>

            <HbGroup :title="__('title_and_background')">
                <TitleStyleFields :cfg="cfg" :variant-options="variantOptions" :has-title="hasTitleField"
                    :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>

        <!-- ============ NEARBY STORES / SHOP BY COUNTRY (always automatic) ============ -->
        <template v-else-if="block.type === 'seller_section' || block.type === 'country_section'">
            <HbGroup :title="block.type === 'seller_section' ? __('stores') : __('countries')">
                <div class="hb-auto-note mb-3">
                    <Info :size="14" />
                    <span>{{ block.type === 'seller_section' ? __('seller_section_auto_hint') : __('country_section_auto_hint') }}</span>
                </div>
                <div class="hb-two">
                    <NumberStepper :label="__('limit')" :min="1" :max="30" suffix="" v-model="cfg.limit" />
                    <div v-if="block.type === 'seller_section'">
                        <label class="hb-lbl">{{ __('show_distance') }}</label>
                        <label class="hb-switch-box form-switch">
                            <span>{{ cfg.show_distance ? __('on') : __('off') }}</span>
                            <input class="form-check-input" type="checkbox" role="switch" v-model="cfg.show_distance">
                        </label>
                    </div>
                </div>
            </HbGroup>

            <HbGroup :title="__('layout')">
                <ChoiceChips v-model="block.layout" :options="toChips(block.type === 'seller_section' ? layoutOptionsSeller : layoutOptions3)" />
                <PlatformTriInput v-if="block.layout === 'grid'" class="mt-3" :label="__('columns')" :hint="__('columns_hint')" :min="1" :max="8" suffix=""
                    :model-value="cfg.grid_columns" @update:model-value="cfg.grid_columns = $event" />
                <div class="mt-3">
                    <label class="hb-lbl">{{ __('name_text_color') }}</label>
                    <ColorInput :model-value="cfg.item_text_color" @update:model-value="cfg.item_text_color = $event" />
                    <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                    <ColorInput :model-value="cfg.item_text_color_dark" @update:model-value="cfg.item_text_color_dark = $event" />
                </div>
            </HbGroup>

            <HbGroup :title="__('title_and_background')">
                <TitleStyleFields :cfg="cfg" :variant-options="variantOptionsNoImage" :has-title="hasTitleField"
                    :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>

        <!-- ============ TEXT SECTION ============ -->
        <template v-else-if="block.type === 'text_section'">
            <HbGroup :title="__('text')">
                <TranslatableInput :label="__('heading')" :model-value="cfg.section_title"
                    @update:model-value="cfg.section_title = $event" :languages="languages" :active-lang="activeLang" />
                <div class="mt-2">
                    <TranslatableInput :label="__('subtitle')" :model-value="cfg.section_subtitle"
                        @update:model-value="cfg.section_subtitle = $event" :languages="languages"
                        :active-lang="activeLang" type="textarea" />
                </div>
                <label class="hb-lbl mt-3">{{ __('text_align') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('text_align_hint')" /></label>
                <ChoiceChips v-model="cfg.text_align" :options="toChips(text_alignOptions)" />
                <div class="hb-two mt-3">
                    <div>
                        <label class="hb-lbl">{{ __('text_color') }}</label>
                        <ColorInput :model-value="cfg.text_color" @update:model-value="cfg.text_color = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.text_color_dark" @update:model-value="cfg.text_color_dark = $event" />
                    </div>
                    <div>
                        <label class="hb-lbl">{{ __('background_color') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('background_color_hint')" /></label>
                        <ColorInput :model-value="cfg.background_color" @update:model-value="cfg.background_color = $event" />
                        <label class="hb-lbl hb-dark-lbl">{{ __('dark_theme') }}</label>
                        <ColorInput :model-value="cfg.background_color_dark" @update:model-value="cfg.background_color_dark = $event" />
                    </div>
                </div>
            </HbGroup>
            <HbGroup :title="__('link')">
                <RedirectPicker :config="cfg" :all-products="allProducts" :all-categories="allCategories" :all-brands="allBrands" :all-pages="allPages" :all-sellers="allSellers"
                    :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>

        <!-- ============ TITLE IMAGE ============ -->
        <template v-else-if="block.type === 'title_image'">
            <HbGroup :title="__('image')">
                <div class="hb-uploads">
                    <HbImageUpload :label="__('app')" :model-value="block.image.app" @update:model-value="block.image.app = $event" />
                    <HbImageUpload :label="__('tablet')" :model-value="block.image.tablet" @update:model-value="block.image.tablet = $event" />
                    <HbImageUpload :label="__('web')" :model-value="block.image.web" @update:model-value="block.image.web = $event" />
                </div>
            </HbGroup>
            <HbGroup :title="__('image_ratio')" :hint="__('image_ratio_hint')">
                <template #action>
                    <button type="button" class="hb-link" @click="sameRatioForAll">{{ __('use_same_for_all') }}</button>
                </template>
                <PlatformAspectInput :model-value="cfg.image_aspect" @update:model-value="cfg.image_aspect = $event" />
            </HbGroup>
            <HbGroup :title="__('link')">
                <RedirectPicker :config="cfg" :all-products="allProducts" :all-categories="allCategories" :all-brands="allBrands" :all-pages="allPages" :all-sellers="allSellers"
                    :languages="languages" :active-lang="activeLang" />
            </HbGroup>
        </template>
        <!-- redirect picker reused after text_section (insertion handled in template above) -->
        <!-- Cards the section adds after the block's own (e.g. Spacing & shape): they share the same layout. -->
        <slot name="after"></slot>
    </div>
</template>

<script>
import BannerItemRow from './BannerItemRow.vue';
import TabItemRow from './TabItemRow.vue';
import HbImageUpload from './HbImageUpload.vue';
import TranslatableInput from './TranslatableInput.vue';
import RedirectPicker from './RedirectPicker.vue';
import PlatformTriInput from './PlatformTriInput.vue';
import PlatformAspectInput from './PlatformAspectInput.vue';
import DimensionSlider from './DimensionSlider.vue';
import ColorInput from './ColorInput.vue';
import HbGroup from './HbGroup.vue';
import NumberStepper from './NumberStepper.vue';
import ChoiceChips from './ChoiceChips.vue';
import BannerList from './BannerList.vue';
import TitleStyleFields from './TitleStyleFields.vue';
import { newBannerItem, newTabItem, TABS_MAX, TAB_LIMIT_MAX, blockHasTitle, dataSourceOptions, DYNAMIC_DATA_SOURCES } from '../homeBuilderHelpers.js';
import { Plus, Info } from 'lucide-vue-next';

export default {
    name: 'BlockEditor',
    components: { Plus, Info, HbGroup, NumberStepper, ChoiceChips, BannerList, TitleStyleFields, BannerItemRow, TabItemRow, HbImageUpload, TranslatableInput, RedirectPicker, PlatformTriInput, PlatformAspectInput, DimensionSlider, ColorInput },
    props: {
        block: { type: Object, required: true },
        languages: { type: Array, default: () => [] },
        activeLang: { type: [Number, String], default: null },
        allProducts: { type: Array, default: () => [] },
        allCategories: { type: Array, default: () => [] },
        // Category subtree for the active category-wise tab. Used by the category
        // target dropdowns; RedirectPicker keeps the full allCategories list.
        scopedCategories: { type: Array, default: () => [] },
        allBrands: { type: Array, default: () => [] },
        allPages: { type: Array, default: () => [] },
        allSellers: { type: Array, default: () => [] },
    },
    computed: {
        /** Carousel styles as picture buttons: each pic is [width, height, opacity] bars. */
        carouselStyleChips() {
            const pics = {
                full_width: [[44, 18]],
                peek: [[6, 13, .45], [30, 18], [6, 13, .45]],
                card: [[20, 18], [20, 18]],
                story: [[12, 20], [12, 20], [12, 20]],
                spotlight: [[8, 13, .45], [28, 21], [8, 13, .45]],
            };
            return this.carousel_styleOptions.map(o => ({ value: o.id, label: o.name, pic: pics[o.id] }));
        },
        /** Auto-scroll speed shown in seconds; stored as milliseconds (speed_ms). */
        speedSec: {
            get() {
                const ms = Number(this.cfg.speed_ms);
                return Number.isFinite(ms) && ms > 0 ? Math.min(8, Math.max(1, ms / 1000)) : 3;
            },
            set(v) {
                const sec = Math.min(8, Math.max(1, Number(v) || 3));
                this.cfg.speed_ms = Math.round(sec * 1000);
            },
        },
        // Options for the category target dropdowns (category section + product
        // slider by-category). Uses the tab's subtree when provided, else the full list.
        categoryOptions() {
            return (this.scopedCategories && this.scopedCategories.length)
                ? this.scopedCategories
                : this.allCategories;
        },
        // Fixed option set — no search box needed.
        carousel_styleOptions() {
            return [
                { id: 'full_width', name: (__('full_width')) },
                { id: 'peek', name: (__('peek')) },
                { id: 'card', name: (__('card')) },
                { id: 'story', name: (__('story')) },
                { id: 'spotlight', name: (__('spotlight')) },
            ];
        },
        // Fixed option set — no search box needed.
        indicatorOptions() {
            return [
                { id: 'dots', name: (__('dots')) },
                { id: 'none', name: (__('none')) },
            ];
        },
        // Fixed option set — no search box needed.
        layoutOptions() {
            return [
                { id: 'horizontal', name: (__('horizontal')) },
                { id: 'grid', name: (__('grid')) },
                { id: 'circular', name: (__('circular')) },
            ];
        },
        // Fixed option set — no search box needed.
        tabsMax() { return TABS_MAX; },
        tabLimitMax() { return TAB_LIMIT_MAX; },
        tabStyleOptions() {
            return [
                { id: 'icon_top', name: (__('icon_above_label')) },
                { id: 'text', name: (__('text_only')) },
            ];
        },
        activeIndicatorOptions() {
            return [
                { id: 'underline', name: __('underline') },
                { id: 'fill', name: __('filled_background') },
                { id: 'outline', name: __('outlined_tab') },
                { id: 'none', name: __('text_color_only') },
            ];
        },
        // An outlined tab may stay hollow; a filled one always has a background.
        activeBgOptions() {
            const opts = [
                { id: 'solid', name: __('solid') },
                { id: 'gradient', name: __('gradient') },
                { id: 'image', name: __('image') },
            ];
            return this.cfg.active_indicator === 'outline'
                ? [{ id: 'none', name: __('none') }, ...opts]
                : opts;
        },
        tabAnimationOptions() {
            return [
                { id: 'none', name: __('none') },
                { id: 'fade', name: __('fade') },
                { id: 'slide', name: __('slide') },
            ];
        },
        // Only fill / outline can paint a background behind the active tab.
        activeTabHasBackground() {
            return ['fill', 'outline'].includes(this.cfg.active_indicator);
        },
        // Something (solid / gradient / image) is actually painted behind the active tab.
        activeTabIsPainted() {
            return this.activeTabHasBackground && this.cfg.active_bg_style !== 'none';
        },
        // Same rule SectionEditor builds the language tabs from, so a visible title
        // always has tabs to translate it in.
        hasTitleField() {
            return blockHasTitle(this.block);
        },
        variantOptions() {
            return [
                { id: 'default', name: (__('default')) },
                { id: 'with_title', name: (__('with_title')) },
                { id: 'with_background', name: (__('with_background')) },
                { id: 'with_color', name: (__('with_color')) },
            ];
        },
        // Fixed option set — no search box needed.
        layoutOptions2() {
            return [
                { id: 'horizontal', name: (__('horizontal')) },
                { id: 'grid', name: (__('grid')) },
                { id: 'list', name: (__('list')) },
            ];
        },
        // Fixed option set — no search box needed.
        data_sourceOptions() {
            return dataSourceOptions();
        },
        layoutOptionsSeller() {
            return [
                { id: 'horizontal', name: (__('horizontal')) },
                { id: 'grid', name: (__('grid')) },
            ];
        },
        // Seller / country lists have no background-image variant.
        variantOptionsNoImage() {
            return this.variantOptions.filter((o) => o.id !== 'with_background');
        },
        // Fixed option set — no search box needed.
        layoutOptions3() {
            return [
                { id: 'horizontal', name: (__('horizontal')) },
                { id: 'grid', name: (__('grid')) },
                { id: 'circular', name: (__('circular')) },
            ];
        },
        // Fixed option set — no search box needed.
        text_alignOptions() {
            return [
                { id: 'left', name: (__('left')) },
                { id: 'center', name: (__('center')) },
                { id: 'right', name: (__('right')) },
            ];
        },
        cfg() {
            return this.block.config;
        },
        // manual/category/brand already choose products; the rest only order them,
        // and only those can be scoped.
        isDynamicSource() {
            return DYNAMIC_DATA_SOURCES.includes(this.cfg.data_source);
        },
        // Fixed option set — no search box needed.
        filterTypeOptions() {
            return [
                { id: 'none', name: (__('no_filter')) },
                { id: 'category', name: (__('by_category')) },
                { id: 'brand', name: (__('by_brand')) },
            ];
        },
        // Fixed option set — no search box needed.
        filterModeOptions() {
            return [
                { id: 'include', name: (__('include_only')) },
                { id: 'exclude', name: (__('exclude_these')) },
            ];
        },
    },
    watch: {
        // Another block type has other cards: lay them out again.
        'block.type'() { this.$nextTick(() => this.layoutCards()); },
    },
    mounted() {
        // Masonry for the wide panel: each card gets a column once (the shorter one) and keeps it; rows are packed by
        // real height, so there are no gaps under short cards. A card that grows only pushes down the cards below it
        // in its own column; nothing jumps across. Narrow panel: one column, the browser lays it out.
        this.cardSizes = new ResizeObserver(() => this.packRows());
        this.cardList = new MutationObserver(() => this.layoutCards());
        this.cardList.observe(this.$el, { childList: true });
        this.cardSizes.observe(this.$el);
        this.layoutCards();
    },
    beforeUnmount() {
        if (this.cardSizes) this.cardSizes.disconnect();
        if (this.cardList) this.cardList.disconnect();
    },
    methods: {
        cards() {
            return [...this.$el.children].filter(c => getComputedStyle(c).display !== 'none');
        },
        twoColumns() {
            return getComputedStyle(this.$el).gridTemplateColumns.split(' ').filter(Boolean).length >= 2;
        },
        // Cards added / removed or the panel width changed: assign columns again (shorter column first).
        layoutCards() {
            const el = this.$el;
            if (!el || !el.children) return;
            const cards = this.cards();
            this.cardSizes.disconnect();
            this.cardSizes.observe(el);
            this.isTwoCol = this.twoColumns();
            if (!this.isTwoCol) {
                [...el.children].forEach(c => { c.style.gridColumn = ''; c.style.gridRow = ''; });
                this.columnOf = new Map();
                return;
            }
            const gap = 12;
            const height = [0, 0];
            this.columnOf = new Map();
            cards.forEach(c => {
                const col = height[0] <= height[1] ? 0 : 1;
                this.columnOf.set(c, col);
                height[col] += c.getBoundingClientRect().height + gap;
                this.cardSizes.observe(c);
            });
            this.packRows();
        },
        // Heights changed: re-stack each column (columns stay as assigned).
        packRows() {
            const el = this.$el;
            if (!el || !this.columnOf) return;
            if (this.twoColumns() !== this.isTwoCol) { this.layoutCards(); return; }
            if (!this.isTwoCol) return;
            const cards = this.cards();
            // A card that just became visible (v-show) has no column yet: assign columns again.
            if (cards.some(c => !this.columnOf.has(c))) { this.layoutCards(); return; }
            const gap = 12;
            const next = [1, 1];
            cards.forEach(c => {
                const col = this.columnOf.get(c);
                const span = Math.max(1, Math.ceil(c.getBoundingClientRect().height + gap));
                const row = `${next[col]} / span ${span}`;
                if (c.style.gridColumn !== String(col + 1)) c.style.gridColumn = String(col + 1);
                if (c.style.gridRow !== row) c.style.gridRow = row;
                next[col] += span;
            });
        },
        // Drop the other list when the scope changes, so a leftover selection can
        // never filter by something the form is no longer showing.
        setFilterType(v) {
            this.cfg.filter_type = v;
            if (v !== 'category') this.cfg.filter_category_ids = [];
            if (v !== 'brand') this.cfg.filter_brand_ids = [];
            if (v === 'none') this.cfg.filter_mode = 'include';
        },
        // Switching the marker picks a sensible background: an outline starts
        // hollow, a fill needs paint.
        setActiveIndicator(v) {
            this.cfg.active_indicator = v;
            if (v === 'outline') this.cfg.active_bg_style = 'none';
            else if (v === 'fill' && this.cfg.active_bg_style === 'none') this.cfg.active_bg_style = 'solid';
        },
        /** [{id, name}] option list -> ChoiceChips options. */
        toChips(list) {
            return (list || []).map(o => ({ value: o.id, label: o.name }));
        },
        /** Copy the App ratio to Tablet and Web. */
        sameRatioForAll() {
            const cur = this.cfg.image_aspect || {};
            const v = typeof cur === 'string' ? cur : (cur.app || '16:9');
            this.cfg.image_aspect = { app: v, tablet: v, web: v };
        },
        addItem() {
            this.block.items.push(newBannerItem());
        },
        addTab() {
            if (this.block.items.length >= TABS_MAX) return;
            this.block.items.push(newTabItem());
        },
        removeItem(i) {
            this.block.items.splice(i, 1);
        },
        moveItem(i, dir) {
            const j = i + dir;
            if (j < 0 || j >= this.block.items.length) return;
            const arr = this.block.items;
            [arr[i], arr[j]] = [arr[j], arr[i]];
        },
    },
};
</script>

<style scoped>
/* Label left, switch right: undo Bootstrap's leading-input layout. Two classes so these also beat body.rtl .form-switch. */
.hb-switch-row.form-switch, .hb-switch-row {
    display: flex !important;
    align-items: center;
    gap: .6rem;
    padding: 0 !important;
    white-space: nowrap;
}
.hb-switch-row .hb-lbl { margin: 0; }
.hb-switch-row.form-switch .form-check-input, .hb-switch-row .form-check-input {
    float: none;
    margin: 0 !important;
    flex-shrink: 0;
}

/* Stacked fields, framed like the platform-wise inputs beside them. */
.hb-stack {
    display: flex;
    flex-direction: column;
    gap: .55rem;
}
.hb-stack .hb-lbl {
    font-size: .75rem;
    font-weight: 500;
    color: var(--ui-text-muted);
}
.hb-lbl {
    display: block;
    font-size: .78rem;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: .3rem;
}
/* Short "what is this for" note under a non-obvious field. */
.hb-hint {
    display: block;
    font-size: .68rem;
    color: var(--ui-text-muted);
    line-height: 1.3;
    margin-bottom: .3rem;
}
/* Info (i) icon next to a label — hint shows on hover. */
.hb-info {
    display: inline-block;
    color: var(--ui-text-muted);
    cursor: help;
    vertical-align: -2px;
}
.hb-info:hover {
    color: var(--theme-primary-500);
}
.hb-pick-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: .35rem;
    max-height: 200px;
    overflow-y: auto;
    border: 1px solid var(--ui-border);
    border-radius: .4rem;
    padding: .5rem;
}
.hb-pick-item {
    display: flex;
    align-items: center;
    gap: .35rem;
    font-size: .8rem;
    margin: 0;
    cursor: pointer;
}
.hb-auto-note {
    display: flex;
    gap: .4rem;
    align-items: flex-start;
    font-size: .78rem;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
    border: 1px dashed var(--ui-border);
    border-radius: .5rem;
    padding: .5rem .65rem;
}
.hb-switch-col {
    display: flex;
    flex-direction: column;
    gap: .2rem;
}
.hb-switch-col .form-check {
    min-height: auto;
    margin: 0;
}
.hb-switch-col .form-check-input {
    margin-top: 0;
}
.hb-two {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .75rem;
}
.hb-muted-note { color: var(--ui-text-muted); font-weight: 600; }
.hb-link {
    background: none;
    border: 0;
    padding: 0;
    color: var(--theme-primary-600, var(--theme-primary-500));
    font-weight: 700;
    font-size: .75rem;
}
.hb-switch-box.form-switch { padding-left: .6rem !important; min-height: 0; }
.hb-autoscroll-toggle.form-switch { padding-left: 0 !important; min-height: 0; }
.hb-switch-box.form-switch,
.hb-autoscroll-toggle.form-switch { padding-left: 0; min-height: 0; }
.hb-switch-box {
    height: 34px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    padding: 0 .6rem;
    border: 1px solid var(--ui-border);
    border-radius: 9px;
    font-size: .78rem;
    font-weight: 600;
    color: var(--ui-text);
    margin: 0;
    cursor: pointer;
}
.hb-switch-box span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.hb-switch-box .form-check-input,
.hb-autoscroll-toggle .form-check-input {
    float: none;
    margin: 0 !important;
    width: 2.1em;
    height: 1.15em;
    flex-shrink: 0;
    cursor: pointer;
}
.hb-autoscroll {
    /* Wraps on a narrow panel: the seconds stepper moves to its own line instead of leaving the card. */
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .75rem;
    margin-top: .75rem;
    padding: .55rem .65rem;
    border-radius: 10px;
    background: var(--ui-surface-muted);
}
.hb-autoscroll-toggle {
    display: inline-flex;
    align-items: center;
    gap: .5rem;
    margin: 0;
    font-size: .8rem;
    font-weight: 700;
    color: var(--ui-text);
    white-space: nowrap;
    cursor: pointer;
}
.hb-autoscroll-range { flex: 1 1 60px; min-width: 0; margin: 0; accent-color: var(--theme-primary-500); }
.hb-autoscroll-num { flex: 0 0 118px; margin-left: auto; }
.hb-autoscroll-range::-webkit-slider-thumb { background: var(--theme-primary-500) !important; }
.hb-autoscroll.is-off .hb-autoscroll-range { opacity: .45; }
.hb-uploads {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .5rem;
}
.hb-colors {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
    gap: .75rem;
}
.hb-add-row {
    width: 100%;
    height: 36px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: .35rem;
    border: 1.5px dashed var(--theme-primary-500);
    border-radius: 10px;
    background: color-mix(in srgb, var(--theme-primary-500) 7%, var(--ui-surface));
    color: var(--theme-primary-600, var(--theme-primary-500));
    font-weight: 700;
    font-size: .82rem;
}
.hb-add-row:disabled { opacity: .5; cursor: not-allowed; }
.hb-hint { display: block; font-size: .72rem; color: var(--ui-text-muted); }
/* Wide settings panel: cards in a fixed two-column grid (left, right, left, right...). Not CSS columns: those
   re-balance whenever a card's height changes, so opening a dropdown or colour picker made cards jump between
   columns. Grid placement never moves a card when something inside it opens. */
@container (min-width: 680px) {
    .hb-block-editor {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        grid-auto-rows: 1px; /* rows are set per card by layoutCards / packRows (masonry) */
        column-gap: .75rem;
        row-gap: 0;
        align-items: start;
    }
    .hb-block-editor > * {
        min-width: 0;
        margin: 0 !important;
    }
}
</style>
