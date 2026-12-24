<template>
    <div class="hb-preview-wrap">
        <!-- platform toggle -->
        <div class="hb-preview-toolbar" :class="'is-' + platform">
            <div class="hb-dev-seg" role="group" :aria-label="__('device', 'Device')">
                <button v-for="p in platforms" :key="p.value" type="button" :aria-label="p.label" :aria-pressed="platform === p.value" :class="{ 'is-on': platform === p.value }" @click="$emit('update:platform', p.value)">
                    <component :is="p.icon" :size="16" />
                </button>
            </div>
            <!-- Preview in the app's light or dark theme (uses each colour's "Dark theme" value) -->
            <div class="hb-dev-seg hb-theme-seg" role="group" :aria-label="__('preview_theme', 'Preview theme')">
                <button type="button" :class="{ 'is-on': !darkPreview }" :aria-pressed="!darkPreview" @click="setPreviewTheme(false)"
                    :aria-label="__('light', 'Light')">
                    <Sun :size="16" />
                </button>
                <button type="button" :class="{ 'is-on': darkPreview }" :aria-pressed="darkPreview" @click="setPreviewTheme(true)"
                    :aria-label="__('dark', 'Dark')">
                    <Moon :size="16" />
                </button>
            </div>
        </div>

        <!-- device frame: phone / tablet / laptop mockup -->
        <div class="hb-device-wrap" :class="'is-' + platform">
        <div class="hb-device" :class="'is-' + platform">
            <span v-if="platform === 'app'" class="hb-dev-island" aria-hidden="true"></span>
            <span v-if="platform === 'tablet'" class="hb-dev-cam" aria-hidden="true"></span>
            <div ref="screen" class="hb-device-screen" :class="{ 'is-dark': darkPreview }" @scroll="onScreenScroll">
                <!-- Page content: at least one screen tall on the phone, so the bottom menu after it sits at the bottom. -->
                <div class="hb-screen-body">
                <!-- Laptop: the site sits in a browser window. -->
                <div v-if="platform === 'web'" class="hb-browser-bar" aria-hidden="true">
                    <span class="hb-browser-dots"><i></i><i></i><i></i></span>
                    <span class="hb-browser-nav"><ArrowLeft :size="13" /><ArrowRight :size="13" /><RotateCw :size="12" /></span>
                    <span class="hb-browser-url"><Lock :size="10" /> yourstore.com</span>
                    <span class="hb-browser-nav is-ghost"><ArrowLeft :size="13" /><ArrowRight :size="13" /><RotateCw :size="12" /></span>
                </div>
                <!-- Effect over the whole home screen: stays in place while the page scrolls. -->
                <div v-if="screenLayers.length" class="hb-fx-screen">
                    <div :style="{ height: Math.max(0, screenHeight - bottomReserve) + 'px' }">
                        <HbEffect v-for="({ scope, ...fx }, i) in screenLayers" :key="i" v-bind="fx" tall />
                    </div>
                </div>
                <!-- Blinkit-style header: dynamic background from active category -->
                <div class="hb-app-header" :class="{ 'is-scrolled': isScrolled }" :style="headerStyle">
                    <HbEffect v-for="({ scope, ...fx }, i) in headerLayers" :key="i" v-bind="fx" />
                    <div v-if="platform !== 'web'" class="hb-app-statusbar">
                        <span>{{ nowTime }}</span>
                        <span class="hb-app-status-right">
                            <Signal :size="11" />
                        </span>
                    </div>
                    <!-- Page Builder: a plain title bar instead of the home header. Store pages (pageHeader) add the
                         store logo and the header icons chosen in page settings; on the website they keep the site
                         header and show the title in a band below it instead. -->
                    <div v-if="variant === 'page' && !webStorePage" class="hb-app-pagebar">
                        <ArrowLeft :size="13" />
                        <img v-if="pageHeader && pageHeader.show_store_logo && pageHeader.logo_url" :src="pageHeader.logo_url" alt="" class="hb-pagebar-logo">
                        <strong class="text-truncate">{{ pageTitle || __('page') }}</strong>
                        <span v-if="pageHeader" class="hb-pagebar-icons" aria-hidden="true">
                            <Search v-if="pageHeader.show_search" :size="13" />
                            <Share2 v-if="pageHeader.show_share" :size="13" />
                            <Info v-if="pageHeader.show_store_info" :size="13" />
                            <span v-if="pageHeader.show_cart" class="hb-pagebar-cart" :class="ctaClass"><ShoppingCart :size="13" /><i>2</i></span>
                        </span>
                    </div>
                    <!-- Website header: logo, delivery address, search, modules, cart, login (one row) -->
                    <div v-if="(variant !== 'page' || webStorePage) && platform === 'web'" class="hb-web-head">
                        <span class="hb-web-brand">
                            <img v-if="storeLogo" :src="storeLogo" alt="">
                            <strong v-else>{{ storeName }}</strong>
                        </span>
                        <span class="hb-web-sep" aria-hidden="true"></span>
                        <span class="hb-web-loc">
                            <MapPin :size="13" />
                            <span class="hb-web-loc-text">
                                <strong>{{ __('deliver_to', 'Deliver to') }}</strong>
                                <small>{{ __('your_address') }} <ChevronDown :size="9" /></small>
                            </span>
                        </span>
                        <span class="hb-web-sep" aria-hidden="true"></span>
                        <span class="hb-web-search">
                            <Search :size="12" />
                            <span class="hb-search-ph">
                                <span v-if="showSearchPrefix" class="hb-search-prefix">{{ __('i_am_looking_for', 'I am looking for…') }}</span>
                                <span class="hb-search-roll"><transition name="hb-roll" mode="out-in"><span :key="suggestIdx + '|' + searchHint" class="hb-search-word">{{ searchHint }}</span></transition></span>
                            </span>
                            <Mic :size="12" class="ms-auto" />
                        </span>
                        <span v-if="previewModules.length > 1" class="hb-web-mods" v-drag-scroll aria-hidden="true">
                            <span v-for="m in previewModules" :key="m.id" class="hb-web-mod" :class="{ active: m.active }" :style="moduleChipStyle(m)">
                                <span v-if="moduleIcon(m).mask" class="hb-mod-icon" :style="moduleIcon(m).style"></span>
                                <img v-else-if="moduleIcon(m).src" :src="moduleIcon(m).src" alt="" class="hb-mod-img">
                                {{ m.name }}
                            </span>
                        </span>
                        <span class="hb-web-sep" aria-hidden="true"></span>
                        <ShoppingCart :size="15" class="hb-web-icon" :class="ctaClass" />
                        <span class="hb-web-login"><User :size="13" /><span class="hb-web-login-text">{{ __('login', 'Login') }}</span></span>
                    </div>

                    <!-- Store page on the website: title band under the site header -->
                    <div v-if="webStorePage" class="hb-web-pageband" :style="pageBandStyle">
                        <img v-if="pageHeader.show_store_logo && pageHeader.logo_url" :src="pageHeader.logo_url" alt="" class="hb-pagebar-logo">
                        <strong class="text-truncate">{{ pageTitle || __('page') }}</strong>
                        <span class="hb-pagebar-icons" aria-hidden="true">
                            <Share2 v-if="pageHeader.show_share" :size="13" />
                            <Info v-if="pageHeader.show_store_info" :size="13" />
                        </span>
                    </div>

                    <!-- Website, category-wise home: category row under the header -->
                    <div v-if="variant !== 'page' && platform === 'web' && homeType === 'category' && categoryTabs && categoryTabs.length" class="hb-web-cats" v-drag-scroll>
                        <button v-for="t in categoryTabs" :key="t.id" type="button" class="hb-web-cat"
                            :class="{ active: String(t.id) === String(activeCategoryId) }" @click="$emit('tab-click', t.id)">
                            <span class="hb-web-cat-icon">
                                <img v-if="t.header_icon_url || t.image_url" :src="resolveImageUrl(t.header_icon_url || t.image_url)" alt="">
                                <span v-else>{{ (t.name || '?')[0] }}</span>
                            </span>
                            <small>{{ t.name }}</small>
                        </button>
                    </div>

                    <!-- Module switcher (showcase only): every active module, the one being edited highlighted -->
                    <div v-if="variant !== 'page' && platform !== 'web' && previewModules.length" class="hb-mod-rail" v-drag-scroll aria-hidden="true">
                        <span v-for="m in previewModules" :key="m.id" class="hb-mod-chip" :class="{ active: m.active }" :style="moduleChipStyle(m)">
                            <span v-if="moduleIcon(m).mask" class="hb-mod-icon" :style="moduleIcon(m).style"></span>
                            <img v-else-if="moduleIcon(m).src" :src="moduleIcon(m).src" alt="" class="hb-mod-img">
                            <span>{{ m.name }}</span>
                        </span>
                    </div>

                    <!-- Delivery location -->
                    <div v-if="variant !== 'page' && platform !== 'web'" class="hb-app-loc-row">
                        <span class="hb-app-loc-pin"><MapPin :size="13" /></span>
                        <div class="hb-app-loc-text">
                            <strong>{{ __('deliver_to', 'Deliver to') }} <ChevronDown :size="11" /></strong>
                            <small>{{ __('your_address') }}</small>
                        </div>
                        <span v-if="subscriptionName" class="hb-app-sub" :class="ctaClass">
                            <span class="hb-app-sub-icon"><Zap :size="10" /></span>
                            <span class="hb-app-sub-name">{{ subscriptionName }}</span>
                        </span>
                    </div>

                    <!-- Search and scan -->
                    <div v-if="variant !== 'page' && platform !== 'web'" class="hb-app-search-row">
                        <div class="hb-app-search">
                            <Search :size="12" />
                            <span class="hb-search-ph">
                                <span v-if="showSearchPrefix" class="hb-search-prefix">{{ __('i_am_looking_for', 'I am looking for…') }}</span>
                                <span class="hb-search-roll"><transition name="hb-roll" mode="out-in"><span :key="suggestIdx + '|' + searchHint" class="hb-search-word">{{ searchHint }}</span></transition></span>
                            </span>
                            <Mic :size="12" class="ms-auto" />
                        </div>
                        <span class="hb-app-scan"><ScanLine :size="14" /></span>
                    </div>

                    <!-- Category-wise home only: clickable category rail (inside the header so it shares its colour) -->
                    <div v-if="variant !== 'page' && platform !== 'web' && homeType === 'category' && categoryTabs && categoryTabs.length" class="hb-cat-rail" v-drag-scroll>
                        <button v-for="t in categoryTabs" :key="t.id" type="button" class="hb-cat-pill"
                            :class="{ active: String(t.id) === String(activeCategoryId) }"
                            @click="$emit('tab-click', t.id)">
                            <span class="hb-cat-pill-icon">
                                <img v-if="t.header_icon_url || t.image_url"
                                    :src="resolveImageUrl(t.header_icon_url || t.image_url)" alt="">
                                <span v-else>{{ (t.name || '?')[0] }}</span>
                            </span>
                            <small>{{ t.name }}</small>
                        </button>
                    </div>
                </div>

                <div v-if="!visibleSections.length" class="hb-preview-empty">
                    <Smartphone :size="12" />
                    <p>{{ __('add_sections_to_see_preview') }}</p>
                </div>

                <div v-for="section in visibleSections" :key="section.id" class="hb-prev-section"
                    :class="{ 'is-selected': section.id === selectedSectionId }"
                    :style="sectionStyle(section)" @click="$emit('edit-section', section.id)">
                    <HbEffect v-for="({ scope, ...fx }, i) in sectionEffects(section)" :key="i" v-bind="fx" />
                    <button type="button" class="hb-prev-edit" @click.stop="$emit('edit-section', section.id)"
                        :title="__('edit')">
                        <Pencil :size="13" />
                    </button>
                    <template v-for="block in section.blocks" :key="block.id">

                        <!-- banner slider -->
                        <div v-if="block.type === 'banner_slider'" class="hb-prev-banner"
                            :class="'style-' + block.config.carousel_style">
                            <template v-if="block.items.length">
                                <!-- story uses top progress bars instead of dots -->
                                <div v-if="block.config.carousel_style === 'story' && block.items.length > 1" class="hb-prev-story-bars">
                                    <span v-for="i in block.items.length" :key="i"
                                        :class="{ on: (i - 1) === currentBannerIdx(block) }"></span>
                                </div>
                                <div class="hb-prev-banner-viewport">
                                    <div class="hb-prev-banner-track" :style="bannerTrackStyle(block)">
                                        <div v-for="(slide, pos) in bannerSlides(block)" :key="pos" class="hb-prev-banner-slide"
                                            :class="{ active: pos === currentBannerIdx(block) + bannerOffset(block) }"
                                            :style="bannerSlideStyle(block, section)">
                                            <img v-if="pickImage(slide.image)" :src="pickImage(slide.image)">
                                            <div v-else class="hb-ph"><ImageIcon :size="22" /></div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <div v-else class="hb-ph hb-ph-banner"><Images :size="26" /></div>
                            <div v-if="block.config.indicator === 'dots' && block.items.length > 1 && block.config.carousel_style !== 'story'"
                                class="hb-prev-dots">
                                <span v-for="i in Math.min(block.items.length, 5)" :key="i"
                                    :class="{ on: (i - 1) === currentBannerIdx(block) }"></span>
                            </div>
                        </div>

                        <!-- grid banner -->
                        <div v-else-if="block.type === 'grid_banner'" class="hb-prev-gridbanner-wrap"
                            :style="productWrapStyle(block)">
                            <div v-if="block.config.variant !== 'default' && titleText(block)"
                                class="hb-prev-sec-title"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ titleText(block) }}</div>
                            <div class="hb-prev-grid"
                                :class="{ 'is-scroll': block.config.grid_layout_type === 'scroll' }"
                                :style="gridBannerStyle(block)">
                                <div v-for="(item, i) in (block.items.length ? block.items : placeholders(gridPlaceholderCount(block)))"
                                    :key="i" class="hb-prev-tile"
                                    :style="tileStyle(block)">
                                    <img v-if="item.image && pickImage(item.image)" :src="pickImage(item.image)">
                                    <div v-else class="hb-ph"><ImageIcon :size="22" /></div>
                                </div>
                            </div>
                        </div>

                        <!-- category section -->
                        <div v-else-if="block.type === 'category_section'" :style="productWrapStyle(block)">
                            <div v-if="block.config.variant !== 'default' && titleText(block)" class="hb-prev-sec-title"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ titleText(block) }}</div>
                            <div class="hb-prev-cats"
                                :class="'cat-' + block.layout" :style="catContainerStyle(block)"
                                v-drag-scroll>
                                <div v-for="c in blockCategories(block)" :key="c.id" class="hb-prev-cat"
                                    :class="{ clickable: isTab(c.id) }"
                                    @click="onCategoryClick(c.id)">
                                    <div class="hb-prev-cat-img" :class="{ circle: block.layout === 'circular' }"
                                        :style="catItemStyle(block)">
                                        <img v-if="c.image_url" :src="c.image_url">
                                        <span v-else>{{ (c.name || '?')[0] }}</span>
                                    </div>
                                    <small :style="block.config.item_text_color ? { color: block.config.item_text_color } : {}">{{ c.name }}</small>
                                </div>
                                <p v-if="!blockCategories(block).length" class="hb-prev-hint">
                                    {{ __('no_categories_found') }}
                                </p>
                            </div>
                        </div>

                        <!-- product slider -->
                        <div v-else-if="block.type === 'product_slider'" class="hb-prev-products-wrap"
                            :style="productWrapStyle(block)">
                            <div v-if="block.config.variant !== 'default' && titleText(block)"
                                class="hb-prev-sec-title"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ titleText(block) }}</div>
                            <div v-if="block.config.variant !== 'default' && subtitleText(block)" class="hb-prev-sec-sub"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ subtitleText(block) }}</div>
                            <div class="hb-prev-products"
                                :class="['lay-' + block.layout, { 'lay-list-web': isWebList(block) }]"
                                :style="productGridStyle(block)" v-drag-scroll>
                                <div v-for="(p, i) in blockProducts(block)" :key="i" class="hb-prev-product"
                                    :style="{ borderRadius: r(block.config.product_card_radius || 0) + 'px' }">
                                    <div class="hb-prev-product-img">
                                        <img v-if="p.image_url" :src="p.image_url">
                                        <div v-else class="hb-ph"><Package :size="20" /></div>
                                    </div>
                                    <div class="hb-prev-product-name">{{ p.name || __('product') }}</div>
                                    <div v-if="productPriceText(p)" class="hb-prev-product-price">
                                        <span class="hb-pp-final">{{ productPriceText(p) }}</span>
                                        <span v-if="productMrpText(p)" class="hb-pp-mrp">{{ productMrpText(p) }}</span>
                                    </div>
                                </div>
                            </div>
                            <span v-if="isApproxSource(block)" class="hb-approx">
                                {{ __('approx_in_preview') }}
                            </span>
                        </div>

                        <!-- product tabs: a tab strip, then the active tab's products drawn
                             exactly like a product slider -->
                        <div v-else-if="block.type === 'product_tabs'" class="hb-prev-products-wrap"
                            :style="productWrapStyle(block)">
                            <div v-if="block.config.variant !== 'default' && titleText(block)"
                                class="hb-prev-sec-title"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ titleText(block) }}</div>

                            <div class="hb-prev-tabs"
                                :class="['tabs-' + (block.config.tab_style || 'icon_top'), 'ind-' + (block.config.active_indicator || 'underline')]"
                                :style="sideInset()" v-drag-scroll>
                                <!-- The active marker is one element that slides to the chosen tab;
                                     an outlined tab also draws the baseline it rises from. -->
                                <template v-if="tabInd[block.id] && (block.config.active_indicator || 'underline') !== 'none'">
                                    <div class="hb-prev-tab-ind" :style="tabIndStyle(block)">
                                        <!-- Raised tab: one smooth path — rounded top, sides sweeping
                                             out into the baseline — optionally filled. -->
                                        <svg v-if="block.config.active_indicator === 'outline'" class="hb-prev-tab-svg"
                                            :width="tabInd[block.id].width + 2 * tabFoot" :height="tabInd[block.id].height"
                                            :viewBox="`0 0 ${tabInd[block.id].width + 2 * tabFoot} ${tabInd[block.id].height}`">
                                            <defs>
                                                <linearGradient :id="'hb-tg-' + block.id" x1="0" y1="0" x2="0" y2="1">
                                                    <stop offset="0" :stop-color="block.config.active_tab_color || '#212529'" />
                                                    <stop offset="1" :stop-color="block.config.active_tab_color_2 || block.config.active_tab_color || '#212529'"
                                                        :stop-opacity="block.config.active_tab_color_2 ? 1 : 0" />
                                                </linearGradient>
                                                <clipPath :id="'hb-tc-' + block.id"><path :d="raisedTabPath(block)" /></clipPath>
                                            </defs>
                                            <image v-if="block.config.active_bg_style === 'image' && pickImage(block.config.active_bg_image)"
                                                :href="pickImage(block.config.active_bg_image)" x="0" y="0" width="100%" height="100%"
                                                preserveAspectRatio="xMidYMid slice" :clip-path="`url(#hb-tc-${block.id})`" />
                                            <path :d="raisedTabPath(block)" :fill="raisedTabFill(block)"
                                                :stroke="outlineColor(block.config)" stroke-width="1.5" />
                                        </svg>
                                    </div>
                                    <template v-if="block.config.active_indicator === 'outline'">
                                        <div class="hb-prev-tab-base" :style="tabBaseStyle(block, 'left')"></div>
                                        <div class="hb-prev-tab-base" :style="tabBaseStyle(block, 'right')"></div>
                                    </template>
                                </template>
                                <div v-for="(tab, ti) in block.items" :key="tab.id || ti" class="hb-prev-tab"
                                    :class="{ active: activeTabIndex(block) === ti }"
                                    :style="tabStyle(block, ti)"
                                    :ref="el => setTabEl(block.id, ti, el)"
                                    @click="tabIdx[block.id] = ti">
                                    <div v-if="(block.config.tab_style || 'icon_top') === 'icon_top'" class="hb-prev-tab-icon"
                                        :style="{ aspectRatio: aspectCss(block.config.tab_image_aspect) }">
                                        <img v-if="pickImage(tab.image)" :src="pickImage(tab.image)">
                                        <div v-else class="hb-ph"><Package :size="14" /></div>
                                    </div>
                                    <span class="hb-prev-tab-label">{{ tabTitle(tab) || (__('tab') + ' ' + (ti + 1)) }}</span>
                                </div>
                            </div>
                            <p v-if="!block.items.length" class="hb-prev-hint">{{ __('no_tabs_added') }}</p>

                            <template v-if="block.items.length">
                                <!-- Keyed on the active tab so the switch animates (fade / slide). -->
                                <transition :name="'hb-tab-' + (block.config.tab_animation || 'none')" mode="out-in">
                                <div class="hb-prev-products" :key="activeTabIndex(block)"
                                    :class="['lay-' + block.layout, { 'lay-list-web': isWebList(block) }]"
                                    :style="productGridStyle(block)" v-drag-scroll>
                                    <div v-for="(p, i) in tabProducts(block)" :key="i" class="hb-prev-product"
                                        :style="{ borderRadius: r(block.config.product_card_radius || 0) + 'px' }">
                                        <div class="hb-prev-product-img">
                                            <img v-if="p.image_url" :src="p.image_url">
                                            <div v-else class="hb-ph"><Package :size="20" /></div>
                                        </div>
                                        <div class="hb-prev-product-name">{{ p.name || __('product') }}</div>
                                        <div v-if="productPriceText(p)" class="hb-prev-product-price">
                                            <span class="hb-pp-final">{{ productPriceText(p) }}</span>
                                            <span v-if="productMrpText(p)" class="hb-pp-mrp">{{ productMrpText(p) }}</span>
                                        </div>
                                    </div>
                                </div>
                                </transition>
                                <span v-if="isApproxSource({ config: selectedProductTab(block).config })" class="hb-approx">
                                    {{ __('approx_in_preview') }}
                                </span>
                            </template>
                        </div>

                        <!-- title image -->
                        <div v-else-if="block.type === 'title_image'" class="hb-prev-title-img">
                            <img v-if="pickImage(block.image)" :src="pickImage(block.image)" :style="titleImgStyle(block)">
                            <div v-else class="hb-ph hb-ph-banner" :style="titleImgStyle(block)"><ImageIcon :size="26" /></div>
                        </div>

                        <!-- brand section -->
                        <div v-else-if="block.type === 'brand_section'" class="hb-prev-brands"
                            :class="'cat-' + block.layout" :style="productWrapStyle(block)">
                            <div v-if="block.config.variant !== 'default' && titleText(block)" class="hb-prev-sec-title"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ titleText(block) }}</div>
                            <div class="hb-prev-brands-list" :class="'cat-' + block.layout"
                                :style="brandListStyle(block)" v-drag-scroll>
                                <div v-for="b in blockBrands(block)" :key="b.id" class="hb-prev-brand">
                                    <div class="hb-prev-brand-img" :class="{ circle: block.layout === 'circular' }"
                                        :style="brandItemStyle(block)">
                                        <img v-if="b.image_url" :src="b.image_url">
                                        <span v-else>{{ (b.name || '?')[0] }}</span>
                                    </div>
                                    <small v-if="block.config.show_name"
                                        :style="block.config.item_text_color ? { color: block.config.item_text_color } : {}">{{ b.name }}</small>
                                </div>
                            </div>
                            <p v-if="!blockBrands(block).length" class="hb-prev-hint">
                                {{ __('no_brands_found') }}
                            </p>
                        </div>

                        <!-- nearby stores (always automatic) -->
                        <div v-else-if="block.type === 'seller_section'" class="hb-prev-brands"
                            :style="productWrapStyle(block)">
                            <div v-if="block.config.variant !== 'default' && titleText(block)" class="hb-prev-sec-title"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ titleText(block) }}</div>
                            <div class="hb-prev-sellers" :class="'cat-' + block.layout" :style="sellerListStyle(block)" v-drag-scroll>
                                <div v-for="(sl, si) in blockSellers(block)" :key="si" class="hb-prev-seller">
                                    <div class="hb-prev-seller-logo">
                                        <img v-if="sl.image_url" :src="sl.image_url">
                                        <Store v-else :size="18" />
                                    </div>
                                    <div class="hb-prev-seller-meta">
                                        <small class="fw-semibold text-truncate d-block"
                                            :style="block.config.item_text_color ? { color: block.config.item_text_color } : {}">{{ sl.name || __('store') }}</small>
                                        <small v-if="block.config.show_distance" class="hb-prev-seller-dist">{{ (1.2 + si * 0.8).toFixed(1) }} km</small>
                                    </div>
                                </div>
                            </div>
                            <span class="hb-approx">{{ __('auto_list_in_preview') }}</span>
                        </div>

                        <!-- shop by country (always automatic) -->
                        <div v-else-if="block.type === 'country_section'" class="hb-prev-brands"
                            :style="productWrapStyle(block)">
                            <div v-if="block.config.variant !== 'default' && titleText(block)" class="hb-prev-sec-title"
                                :style="block.config.text_color ? { color: block.config.text_color } : {}">{{ titleText(block) }}</div>
                            <div class="hb-prev-brands-list" :class="'cat-' + block.layout" :style="brandListStyle(block)" v-drag-scroll>
                                <div v-for="(ct, ci) in blockCountries(block)" :key="ci" class="hb-prev-brand">
                                    <div class="hb-prev-brand-img" :class="{ circle: block.layout === 'circular' }" :style="brandItemStyle(block)">
                                        <img v-if="ct.image_url" :src="ct.image_url">
                                        <Globe v-else :size="16" />
                                    </div>
                                    <small :style="block.config.item_text_color ? { color: block.config.item_text_color } : {}">{{ ct.name || __('country') }}</small>
                                </div>
                            </div>
                            <span class="hb-approx">{{ __('auto_list_in_preview') }}</span>
                        </div>

                        <!-- text section -->
                        <div v-else-if="block.type === 'text_section'" class="hb-prev-text"
                            :style="textSectionStyle(block)">
                            <div class="hb-prev-text-heading" v-if="titleText(block)">{{ titleText(block) }}</div>
                            <div class="hb-prev-text-sub" v-if="subtitleText(block)">{{ subtitleText(block) }}</div>
                            <p v-if="!titleText(block) && !subtitleText(block)" class="hb-prev-hint mb-0">
                                {{ __('enter_heading') }}
                            </p>
                        </div>

                    </template>
                </div>
                </div>
                <!-- The app's cart bar and bottom menu sit over the page. Whole-screen effects stop above them. -->
                <div v-if="platform === 'app' && variant !== 'page'" class="hb-app-bottom" aria-hidden="true">
                    <!-- The floating spin wheel button, when the module has a live spin the wheel campaign with it switched on. -->
                    <span v-if="spinButton" class="hb-app-spin" :class="[spinButton.position === 'left' ? 'is-left' : 'is-right', ctaClass]" :style="{ background: spinWheelBackground }">
                        <span class="hb-app-spin-hub"></span>
                    </span>
                    <div class="hb-app-cartbar" :class="ctaClass"><span class="hb-app-cartbar-img"></span><ArrowRight :size="12" /></div>
                    <div class="hb-app-nav">
                        <span class="is-on"><Home :size="14" /><small>{{ __('home', 'Home') }}</small></span>
                        <span><LayoutGrid :size="14" /><small>{{ __('category', 'Category') }}</small></span>
                        <span><Heart :size="14" /><small>{{ __('wishlist', 'Wishlist') }}</small></span>
                        <span><User :size="14" /><small>{{ __('profile', 'Profile') }}</small></span>
                    </div>
                </div>
            </div>
            <span v-if="platform !== 'web'" class="hb-dev-home" aria-hidden="true"></span>
        </div>
        </div>

        <!-- Approximation disclaimer. -->
        <div class="hb-preview-note">
            <Info :size="14" /> {{ __('preview_is_approximate_actual_may_vary') }}
        </div>
    </div>
</template>

<script>
import { pickText, IMAGE_ASPECT_DEFAULTS, resolveImageUrl, AUTO_LIST_DEFAULT_LIMIT, gradientCss } from '../../homeBuilderHelpers.js';
import axios from 'axios';
import HbEffect from './HbEffect.vue';
import { pickEffect } from '../../effectHelpers.js';
import {
    Signal, ChevronDown, User, Search, Mic, Smartphone, Tablet, Monitor,
    Image as ImageIcon, Images, Package, Info, Pencil, ArrowLeft, Store, Globe, Lock, ArrowRight, RotateCw,
    MapPin, ScanLine, ShoppingCart, Sun, Moon, Share2, Home, LayoutGrid, Heart, Zap,
} from 'lucide-vue-next';

const THEME_KEY = 'hb_preview_theme';

/** Dark preview: every colour key with a non-empty "<key>_dark" twin uses the twin (deep, arrays included). */
function darkConfig(value) {
    if (Array.isArray(value)) return value.map(darkConfig);
    if (!value || typeof value !== 'object') return value;
    const out = {};
    Object.keys(value).forEach(k => {
        const twin = value[k + '_dark'];
        out[k] = (typeof twin === 'string' && twin.trim()) ? twin : darkConfig(value[k]);
    });
    return out;
}

export default {
    name: 'LivePreview',
    components: { HbEffect,
        Signal, ChevronDown, User, Search, Mic, Smartphone, Tablet, Monitor,
        ImageIcon, Images, Package, Info, Pencil, ArrowLeft, Store, Globe, Lock, ArrowRight, RotateCw,
        MapPin, ScanLine, ShoppingCart, Sun, Moon, Share2, Home, LayoutGrid, Heart, Zap,
    },
    directives: {
        // Click-and-drag horizontal scrolling (scrollbars are hidden). A drag past a
        // few px also cancels the click so chip taps don't fire while scrolling.
        dragScroll: {
            mounted(el) {
                let down = false, moved = false, startX = 0, startScroll = 0;
                el.style.cursor = 'grab';
                const onDown = (e) => {
                    down = true; moved = false; startX = e.pageX; startScroll = el.scrollLeft;
                    el.style.cursor = 'grabbing';
                    // The drag is the scroll; the browser must not also start selecting
                    // text or lifting an image out of the frame.
                    e.preventDefault();
                };
                // Native image drag would otherwise win over the scroll on the first move.
                const onDragStart = (e) => e.preventDefault();
                const onMove = (e) => {
                    if (!down) return;
                    const dx = e.pageX - startX;
                    if (Math.abs(dx) > 3) moved = true;
                    el.scrollLeft = startScroll - dx;
                };
                const onUp = () => { down = false; el.style.cursor = 'grab'; };
                const onClick = (e) => { if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; } };
                const onWheel = (e) => {
                    if (el.scrollWidth <= el.clientWidth) return;
                    if (Math.abs(e.deltaY) > Math.abs(e.deltaX) && e.deltaY !== 0) {
                        el.scrollLeft += e.deltaY;
                        e.preventDefault();
                    }
                };
                el.addEventListener('mousedown', onDown);
                el.addEventListener('dragstart', onDragStart);
                el.addEventListener('click', onClick, true);
                el.addEventListener('wheel', onWheel, { passive: false });
                window.addEventListener('mousemove', onMove);
                window.addEventListener('mouseup', onUp);
                el._ds = { onMove, onUp, onWheel };
            },
            unmounted(el) {
                if (el._ds) {
                    window.removeEventListener('mousemove', el._ds.onMove);
                    window.removeEventListener('mouseup', el._ds.onUp);
                    if (el._ds.onWheel) el.removeEventListener('wheel', el._ds.onWheel);
                }
            },
        },
    },
    props: {
        config: { type: Object, default: () => ({ sections: [] }) },
        languages: { type: Array, default: () => [] },
        activeLang: { type: [Number, String], default: null },
        defaultLang: { type: [Number, String], default: null },
        allProducts: { type: Array, default: () => [] },
        allCategories: { type: Array, default: () => [] },
        allBrands: { type: Array, default: () => [] },
        allSellers: { type: Array, default: () => [] },
        allCountries: { type: Array, default: () => [] },
        platform: { type: String, default: 'app' },
        categoryTabs: { type: Array, default: () => [] },
        activeCategoryId: { type: [Number, String], default: null },
        selectedSectionId: { type: [Number, String], default: null },
        homeType: { type: String, default: 'module' },
        // 'home' renders the delivery/search header; 'page' a plain title bar.
        variant: { type: String, default: 'home' },
        pageTitle: { type: String, default: '' },
        moduleName: { type: String, default: '' },
        // Active modules for the header's module row ({ id, name, image_url }) and the one being edited.
        modules: { type: Array, default: () => [] },
        activeModuleId: { type: [Number, String], default: null },
        headerColor: { type: String, default: '' },
        titleColor: { type: String, default: '' },
        // Page bar in the dark theme; empty = the client's own dark colours.
        headerColorDark: { type: String, default: '' },
        titleColorDark: { type: String, default: '' },
        // Seller store pages: { show_search, show_share, show_cart, show_store_logo, show_store_info, logo_url }.
        pageHeader: { type: Object, default: null },
    },
    emits: ['update:platform', 'tab-click', 'edit-section'],
    created() {
        // Plain property on purpose — reactive state here would re-render on write.
        this._shuffleCache = {};
    },
    data() {
        return {
            screenHeight: 0,
            platforms: [
                { value: 'app', icon: 'Smartphone', label: __('phone') },
                { value: 'tablet', icon: 'Tablet', label: __('tablet') },
                { value: 'web', icon: 'Monitor', label: __('web') },
            ],
            bannerIdx: {},          // block.id -> current index
            tabIdx: {},             // product_tabs block.id -> selected tab index
            // product_tabs block.id -> measured box of the active tab (drives the sliding marker).
            tabInd: {},
            tabFoot: 8,             // how far a raised tab's sides sweep out into the baseline
            bannerTimers: {},       // block.id -> interval handle
            suggestIdx: 0,          // which search suggestion is shown
            darkPreview: (() => { try { return localStorage.getItem(THEME_KEY) === 'dark'; } catch (e) { return false; } })(),
            screenW: 0,             // measured width of the preview screen (drives radiusScale)
            isScrolled: false,      // tracks whether the preview screen is scrolled down
            subscriptionName: '',   // membership button beside the delivery address (app and tablet)
            spinButton: null,       // floating spin wheel button of the module (null = none): { position, colors }
        };
    },
    computed: {
        /** Height (px) the app's cart bar and bottom menu cover at the bottom of the screen (app only). */
        // Header "Button animation" (None / Pulse / Bounce): drawn here on the cart buttons of the mock screen.
        ctaClass() {
            const a = this.config && this.config.cta_animation;
            return ['pulse', 'bounce', 'shake', 'wiggle', 'heartbeat', 'glow', 'float'].includes(a) ? 'hb-cta-' + a : '';
        },
        // The wheel's segment colours as a pie, like the button in the app.
        spinWheelBackground() {
            const cols = (this.spinButton && this.spinButton.colors) || [];
            if (!cols.length) return '#f59e0b';
            const step = 100 / cols.length;
            return 'conic-gradient(' + cols.map((c, i) => `${c} ${(i * step).toFixed(2)}% ${((i + 1) * step).toFixed(2)}%`).join(', ') + ')';
        },
        // The cart bar and bottom menu (96px) and, when shown, the spin wheel button above them (34px + a gap): whole-screen effects
        // stop above all of them, so an effect resting at the bottom never overlaps the wheel.
        bottomReserve() { return this.platform === 'app' && this.variant !== 'page' ? 96 + (this.spinButton ? 44 : 0) : 0; },
        // The preview screen is narrower than the real device (a 240-320px phone for a ~390px one), so radius
        // values from the settings (real-device px) are scaled by the same ratio. Without this a 16px corner
        // on a small preview looked like a round shape; now corners keep the same proportions on every screen.
        radiusScale() {
            const realWidth = { app: 390, tablet: 820, web: 1280 }[this.platform] || 390;
            if (!this.screenW) return 1;
            return Math.min(1, this.screenW / realWidth);
        },
        visibleSections() {
            return (this.viewConfig.sections || []).filter(
                s => s.active !== false && (!s.platforms || s.platforms[this.platform] !== false)
            );
        },
        activeTab() {
            return (this.categoryTabs || []).find(t => String(t.id) === String(this.activeCategoryId)) || null;
        },
        webStorePage() {
            return this.variant === 'page' && !!this.pageHeader && this.platform === 'web';
        },
        // Store / custom page top bar: the light colours in the light preview, the dark ones in the dark preview.
        pageBarStyle() {
            return this.darkPreview
                ? { background: this.headerColorDark || '#16181c', color: this.titleColorDark || '#e5e7eb' }
                : { background: this.headerColor || '#fff', color: this.titleColor || '#111' };
        },
        pageBandStyle() {
            return this.pageBarStyle;
        },
        headerStyle() {
            // The header is sticky: see-through colours or images get a solid base (the screen colour), so the
            // page scrolling underneath never shows through it.
            const style = this.headerLook;
            const solid = this.darkPreview ? '#16181c' : '#fff';
            const bg = style.background;
            if (!bg) return { ...style, backgroundColor: solid };
            const layer = /gradient\(/.test(bg) ? bg : `linear-gradient(${bg}, ${bg})`;
            return { ...style, background: `${layer}, ${solid}` };
        },
        headerLook() {
            const c = this.viewConfig || {};
            // Store page on the website: the site header keeps its plain look, the colours go to the title band.
            if (this.webStorePage) {
                return this.darkPreview ? { background: '#16181c', color: '#e5e7eb' } : { background: '#fff', color: '#111' };
            }
            if (this.variant === 'page') {
                return this.pageBarStyle;
            }
            // Header background: root keys of the layout (module) or of the active tab (category).
            const base = c.text_color ? { color: c.text_color } : {};
            const catBg = this.pickImage(c.background_image_url);
            if (c.background_theme === 'image' && catBg) {
                return {
                    ...base,
                    backgroundImage: `url(${catBg})`,
                    backgroundSize: 'cover',
                    backgroundPosition: 'center',
                };
            }
            const grad = this.headerGradient;
            if (grad) return { ...base, background: gradientCss(grad) };
            return { ...base, background: this.colorToGradient(c.background_color || '#FFE94B') };
        },
        // Header gradient in use (null for a solid colour or an image). The dark preview uses the
        // dark gradient, or the light one when "same as light" is on (dark gradient left empty).
        headerGradient() {
            const c = this.config || {};
            if (this.variant === 'page' || c.background_theme === 'image' || c.background_fill !== 'gradient') return null;
            const g = (this.darkPreview && c.background_gradient_dark) ? c.background_gradient_dark : c.background_gradient;
            return gradientCss(g) ? g : null;
        },
        // Header module row: active modules, the edited one first-class; falls back to just the module name.
        previewModules() {
            const list = (this.modules || []).map(m => ({ id: m.id, name: m.name, image_url: m.image_url, active: String(m.id) === String(this.activeModuleId) }));
            if (list.length) return list;
            return this.moduleName ? [{ id: 0, name: this.moduleName, image_url: '', active: true }] : [];
        },
        // The settings as the preview reads them: dark-theme colours swapped in when the dark preview is on.
        viewConfig() {
            return this.darkPreview ? darkConfig(this.config || {}) : (this.config || {});
        },
        // Module button colours in use: none while the switch is off; light ones in the dark preview with "same as light".
        moduleColors() {
            const raw = this.config || {};
            if (!raw.module_colors_enabled) return {};
            return (this.darkPreview && !raw.module_colors_dark_same) ? this.viewConfig : raw;
        },
        // Module icon colour in the header: the active (white) chip takes the header's background colour, or its
        // text colour when the header uses a background image; other chips use the header text colour.
        moduleIconColor() {
            const c = this.viewConfig || {};
            if (c.background_theme === 'image' && this.pickImage(c.background_image_url)) return c.text_color || '#1f2937';
            // Gradient: the first stop's colour, without its opacity (the icon sits on a white chip).
            const g = this.headerGradient;
            if (g && g.stops && g.stops.length) {
                const first = [...g.stops].sort((a, b) => a.position - b.position)[0];
                return String(first.color).slice(0, 7);
            }
            return c.background_color || '#FFE94B';
        },
        storeName() { return window.appName || __('store', 'Store'); },
        storeLogo() { return window.appLogo || ''; },
        // Search suggestions take turns in the search box (like the apps); none set: "Search products".
        searchSuggestions() {
            const list = (this.viewConfig && this.viewConfig.search_suggestions) || [];
            return list.map(x => String(x || '').trim()).filter(Boolean);
        },
        searchHint() {
            const list = this.searchSuggestions;
            return list.length ? list[this.suggestIdx % list.length] : __('search_products');
        },
        // "I am looking for…" before the suggestion where there is room (web, tablet).
        showSearchPrefix() {
            return this.searchSuggestions.length > 0 && this.platform !== 'app';
        },
        screenLayers() {
            // A page (not the home screen) has one effect area: the whole screen.
            return this.effectLayers(this.config).filter(fx => this.variant === 'page' || fx.scope === 'screen');
        },
        headerLayers() {
            return this.variant === 'page' ? [] : this.effectLayers(this.config).filter(fx => fx.scope !== 'screen');
        },
        nowTime() {
            const d = new Date();
            const h = d.getHours();
            const m = String(d.getMinutes()).padStart(2, '0');
            return `${h}:${m}`;
        },
    },
    watch: {
        activeModuleId() {
            if (this.variant !== 'page') this.loadSpinButton();
        },
        config: {
            deep: true,
            handler() {
                this.syncBannerTimers();
            },
        },
        platform() {
            this.isScrolled = false;
            this.$nextTick(() => {
                if (this.$refs.screen) this.$refs.screen.scrollTop = 0;
            });
        },
        activeCategoryId() {
            if (this.$refs.screen) {
                this.$refs.screen.scrollTop = 0;
                this.isScrolled = false;
            }
        },
    },
    mounted() {
        if (this.variant !== 'page') { this.loadSubscriptionName(); this.loadSpinButton(); }
        this.screenObserver = new ResizeObserver(() => { this.screenHeight = this.$refs.screen.clientHeight; });
        this.screenObserver.observe(this.$refs.screen);
        // Rotate the search suggestions every 2.2 s (only when there is more than one).
        this._suggestTimer = setInterval(() => {
            if (this.searchSuggestions.length > 1) this.suggestIdx = (this.suggestIdx + 1) % this.searchSuggestions.length;
        }, 2200);
        this.syncBannerTimers();
        this.measureTabIndicators();
        this._onResize = () => this.measureTabIndicators();
        window.addEventListener('resize', this._onResize);
        this.observeScreen();
    },
    updated() {
        // Tab boxes move whenever the strip re-renders (new tab, label edit, platform switch).
        this.measureTabIndicators();
        this.observeScreen();
    },
    beforeUnmount() {
        this.screenObserver.disconnect();
        clearInterval(this._suggestTimer);
        Object.values(this.bannerTimers).forEach(t => clearInterval(t));
        this.bannerTimers = {};
        window.removeEventListener('resize', this._onResize);
        if (this._screenObserver) this._screenObserver.disconnect();
    },
    methods: {
        // Shown only when the programme has a name and a plan on sale; a failed call just leaves it out.
        async loadSubscriptionName() {
            try {
                const { data } = await axios.get(this.$apiUrl + '/subscription_plans/setting');
                const setting = data.status === 1 ? data.data : null;
                this.subscriptionName = setting && setting.has_active_plan ? setting.subscription_name : '';
            } catch (e) {
                this.subscriptionName = '';
            }
        },
        // The floating spin wheel button of the edited module (app only); a failed call just leaves it out.
        async loadSpinButton() {
            try {
                const { data } = await axios.get(this.$apiUrl + '/home_layouts/spin_button', { params: { module_id: this.activeModuleId || undefined } });
                this.spinButton = data.status === 1 && data.data && data.data.enabled ? data.data : null;
            } catch (e) {
                this.spinButton = null;
            }
        },
        onScreenScroll(e) {
            const top = (e && e.target) ? e.target.scrollTop : (this.$refs.screen ? this.$refs.screen.scrollTop : 0);
            this.isScrolled = top > 10;
        },
        // Watch the preview screen's width (device switch, window resize, panel resize).
        observeScreen() {
            const el = this.$refs.screen;
            if (!el || el === this._observedScreen || typeof ResizeObserver === 'undefined') return;
            if (this._screenObserver) this._screenObserver.disconnect();
            this._screenObserver = new ResizeObserver(([entry]) => {
                const w = Math.round(entry.contentRect.width);
                if (w && w !== this.screenW) this.screenW = w;
            });
            this._screenObserver.observe(el);
            this._observedScreen = el;
        },
        /** A radius from the settings (real-device px), scaled to the preview screen. */
        r(px) {
            const n = Number(px) || 0;
            return Math.round(n * this.radiusScale * 10) / 10;
        },
        // Module icons are drawn as a mask filled with the header colour. A mask only loads from this site, so icons
        // hosted on this app are read by path; icons on another host (external storage) keep their own colours.
        moduleIcon(m) {
            if (!m || !m.image_url) return { mask: false, src: '' };
            const src = resolveImageUrl(m.image_url);
            let url;
            try { url = new URL(src, window.location.href); } catch (e) { return { mask: false, src }; }
            const appHosts = [window.location.host];
            try { appHosts.push(new URL(window.baseUrl).host); } catch (e) { /* no base url */ }
            const local = appHosts.includes(url.host) || ['localhost', '127.0.0.1'].includes(url.hostname);
            if (!local) return { mask: false, src };
            const path = url.pathname + url.search;
            // Custom module button colours (switch on) win; off keeps the automatic colour (header colour / text colour).
            const c = this.moduleColors;
            const color = m.active ? (c.module_active_icon_color || this.moduleIconColor) : (c.module_icon_color || 'currentColor');
            return { mask: true, src, style: { '--hb-icon': `url("${path}")`, backgroundColor: color } };
        },
        // Module button background + text colour from Header Settings, only while "Custom module button colours" is
        // on (off = system theme colours). Dark preview reads the *_dark twins (or the light ones when "same as light").
        moduleChipStyle(m) {
            const c = this.moduleColors;
            const color = m.active ? c.module_active_text_color : c.module_text_color;
            const bg = m.active ? c.module_active_bg_color : c.module_bg_color;
            return { ...(color ? { color } : {}), ...(bg ? { background: bg } : {}) };
        },
        setPreviewTheme(dark) {
            this.darkPreview = dark;
            try { localStorage.setItem(THEME_KEY, dark ? 'dark' : 'light'); } catch (e) { /* not remembered */ }
        },
        resolveImageUrl,
        currentBannerIdx(block) {
            return this.bannerIdx[block.id] || 0;
        },
        // Slide geometry per carousel style: w = slide width %, gap px,
        // center = active slide centered (neighbors peek both sides).
        bannerGeo(style) {
            switch (style) {
                case 'peek':      return { w: 80, gap: 8, center: false };
                case 'card':      return { w: 84, gap: 10, center: true };
                case 'spotlight': return { w: 70, gap: 10, center: true };
                case 'story':     return { w: 100, gap: 0, center: false };
                default:          return { w: 100, gap: 0, center: false }; // full_width
            }
        },
        // Slides as rendered: the real items, plus a wrap-around clone at each end
        // for a centred loop (otherwise the first/last slide has a blank neighbour).
        bannerSlides(block) {
            const items = block.items || [];
            if (!this.bannerOffset(block)) {
                return items;
            }
            return [items[items.length - 1], ...items, items[0]];
        },
        /** 1 when wrap-around clones are rendered, else 0. */
        bannerOffset(block) {
            const items = block.items || [];
            return this.bannerGeo(block.config.carousel_style).center
                && block.config.infinite_loop !== false
                && items.length > 1 ? 1 : 0;
        },
        bannerTrackStyle(block) {
            const g = this.bannerGeo(block.config.carousel_style);
            const idx = this.currentBannerIdx(block) + this.bannerOffset(block);
            const step = `(${g.w}% + ${g.gap}px)`;
            const x = g.center
                ? `calc((100% - ${g.w}%) / 2 - ${idx} * ${step})`
                : `calc(-1 * ${idx} * ${step})`;
            return { transform: `translateX(${x})` };
        },
        bannerSlideStyle(block, section) {
            const g = this.bannerGeo(block.config.carousel_style);
            const style = {
                flex: `0 0 ${g.w}%`,
                maxWidth: `${g.w}%`,
                marginRight: g.gap + 'px',
                aspectRatio: this.blockAspect(block),
            };
            // The section's border radius rounds the banner image itself.
            if (section) {
                style.borderRadius = this.cornerRadiusCss(section);
            }
            return style;
        },
        syncBannerTimers() {
            // Collect every banner_slider block across all sections.
            const active = {};
            (this.viewConfig.sections || []).forEach(sec => {
                (sec.blocks || []).forEach(b => {
                    if (b.type !== 'banner_slider') return;
                    active[b.id] = b;
                });
            });
            // Stop timers whose block disappeared or no longer needs rotation.
            Object.keys(this.bannerTimers).forEach(id => {
                const b = active[id];
                const wantAuto = b && b.config && b.config.auto_scroll && (b.items || []).length > 1;
                if (!wantAuto) {
                    clearInterval(this.bannerTimers[id]);
                    delete this.bannerTimers[id];
                }
            });
            // Start timers for new auto-scrolling banners.
            Object.keys(active).forEach(id => {
                const b = active[id];
                const wantAuto = b.config && b.config.auto_scroll && (b.items || []).length > 1;
                if (!wantAuto) return;
                if (this.bannerTimers[id]) return; // already running
                const interval = Math.max(300, Number(b.config.speed_ms) || 3000);
                if (this.bannerIdx[id] == null) this.bannerIdx[id] = 0;
                this.bannerTimers[id] = setInterval(() => {
                    const blk = (this.viewConfig.sections || []).flatMap(s => s.blocks || [])
                        .find(x => x.id === id);
                    if (!blk) return;
                    const count = (blk.items || []).length;
                    if (!count) return;
                    const next = ((this.bannerIdx[id] || 0) + 1) % count;
                    if (!blk.config.infinite_loop && next === 0) {
                        // stop at end when no infinite loop
                        clearInterval(this.bannerTimers[id]);
                        delete this.bannerTimers[id];
                        return;
                    }
                    this.bannerIdx[id] = next;
                }, interval);
            });
        },
        autoLimit(block) {
            const n = Number(block.config.limit);
            return n > 0 ? n : AUTO_LIST_DEFAULT_LIMIT;
        },
        // Empty pick list = automatic (mirrors the resolver): active brands, capped by limit.
        blockBrands(block) {
            const ids = (block.config.brand_ids || []).map(Number);
            if (!ids.length) return this.allBrands.slice(0, this.autoLimit(block));
            return ids.map(id => this.allBrands.find(b => Number(b.id) === id)).filter(Boolean);
        },
        blockSellers(block) {
            const list = this.allSellers.slice(0, this.autoLimit(block));
            return list.length ? list : this.placeholders(Math.min(this.autoLimit(block), 4));
        },
        blockCountries(block) {
            const list = this.allCountries.slice(0, this.autoLimit(block));
            return list.length ? list : this.placeholders(Math.min(this.autoLimit(block), 5));
        },
        sellerListStyle(block) {
            const gap = this.dev(block.config.brand_gap, 8, true);
            if (block.layout === 'grid') {
                const cols = this.dev(block.config.grid_columns, 2);
                return { display: 'grid', gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))`, gap: gap + 'px', ...this.sideInset() };
            }
            return { gap: gap + 'px', ...this.sideInset() };
        },
        subtitleText(block) {
            return pickText(block.config.section_subtitle, this.activeLang, this.defaultLang);
        },
        textSectionStyle(block) {
            const cfg = block.config;
            return {
                textAlign: cfg.text_align || 'left',
                color: cfg.text_color || '',
                background: cfg.background_color || '',
                padding: '12px 14px',
            };
        },
        isTab(id) {
            return this.categoryTabs.some(t => String(t.id) === String(id));
        },
        onCategoryClick(id) {
            // A category chip jumps to that category's tab when one exists.
            if (this.isTab(id)) this.$emit('tab-click', id);
        },
        pickImage(img) {
            if (!img) return '';
            if (typeof img === 'string') return resolveImageUrl(img);
            return resolveImageUrl(img[this.platform] || img.app || img.web || img.tablet || '');
        },
        effectLayers(cfg) {
            const c = pickEffect(cfg);
            return [c, c.effect_second, ...(c.effect_more || [])].filter(Boolean).filter(layer => !layer.effect_platforms || layer.effect_platforms[this.platform] !== false).map(layer => ({ ...this.effectProps(layer), scope: layer.effect_scope || 'header' })).filter(fx => fx.effect !== 'none');
        },
        effectProps(c) {
            const image = c.effect === 'image' ? resolveImageUrl(c.effect_image) : '';
            return {
                effect: c.effect === 'image' && !image ? 'none' : (c.effect || 'none'),
                speed: c.effect_speed || 'normal',
                intensity: c.effect_intensity || 'normal',
                color: (this.darkPreview && c.effect_color_dark) || c.effect_color || '',
                image,
                direction: c.effect_direction || 'down',
                position: c.effect_position || '',
                path: c.effect_path || 'straight',
            };
        },
        sectionEffects(section) {
            return this.effectLayers(section.blocks && section.blocks[0] && section.blocks[0].config);
        },
        sectionStyle(section) {
            const style = {
                marginTop: (section.margin_top || 0) + 'px',
                marginBottom: (section.margin_bottom || 0) + 'px',
            };
            // A banner slider rounds its slides, not the section box — rounding the box
            // would clip the peeking neighbours of a centred carousel.
            if (section.type === 'banner_slider') {
                return style;
            }
            // Corners in CSS order (TL TR BR BL).
            const c = this.corners(section.border_radius);
            const rounded = c.top_left || c.top_right || c.bottom_left || c.bottom_right;
            style.borderRadius = `${this.r(c.top_left)}px ${this.r(c.top_right)}px ${this.r(c.bottom_right)}px ${this.r(c.bottom_left)}px`;
            style.overflow = rounded ? 'hidden' : 'visible';
            return style;
        },
        /** Corner radii of a section, as a CSS value (TL TR BR BL). */
        cornerRadiusCss(section) {
            const c = this.corners(section && section.border_radius);
            return `${this.r(c.top_left)}px ${this.r(c.top_right)}px ${this.r(c.bottom_right)}px ${this.r(c.bottom_left)}px`;
        },
        /** Four corners, from either a plain number or a corner map. */
        corners(value) {
            if (value == null || value === '') value = 0;
            if (typeof value === 'number' || typeof value === 'string') {
                const n = Number(value) || 0;
                return { top_left: n, top_right: n, bottom_left: n, bottom_right: n };
            }
            return {
                top_left: Number(value.top_left) || 0,
                top_right: Number(value.top_right) || 0,
                bottom_left: Number(value.bottom_left) || 0,
                bottom_right: Number(value.bottom_right) || 0,
            };
        },
        // Convert a per-platform "w:h" map to a CSS aspect-ratio value.
        aspectCss(map) {
            const raw = (map && map[this.platform]) || IMAGE_ASPECT_DEFAULTS[this.platform] || '16:9';
            const parts = String(raw).split(':');
            const w = Number(parts[0]);
            const h = Number(parts[1]);
            return (w > 0 && h > 0) ? `${w} / ${h}` : '16 / 9';
        },
        // Banner/tile image ratio (banner_slider / grid_banner tiles / title_image).
        blockAspect(block) {
            return this.aspectCss(block.config && block.config.image_aspect);
        },
        // Ratio for the with_background image (separate from the banner ratio).
        bgAspect(block) {
            return this.aspectCss(block.config && block.config.bg_image_aspect);
        },
        tileStyle(block) {
            return {
                borderRadius: this.r(block.config.tile_radius ?? 6) + 'px',
                aspectRatio: this.blockAspect(block),
            };
        },
        titleImgStyle(block) {
            return { aspectRatio: this.blockAspect(block), objectFit: 'cover', width: '100%' };
        },
        pillIconStyle(t) {
            const url = resolveImageUrl(t.header_icon_url || t.image_url);
            return url ? { backgroundImage: `url(${url})` } : {};
        },
        placeholders(n) {
            return Array.from({ length: n }, () => ({}));
        },
        titleText(block) {
            return pickText(block.config.section_title, this.activeLang, this.defaultLang, true);
        },
        isApproxSource(block) {
            return ['top_selling', 'best_rated', 'recently_visited'].includes(block.config.data_source);
        },
        /* ---- product_tabs ------------------------------------------------ */
        activeTabIndex(block) {
            const n = (block.items || []).length;
            const i = this.tabIdx[block.id] ?? 0;
            return n ? Math.min(i, n - 1) : 0;
        },
        // Not `activeTab` — that computed is the category rail's selected tab.
        selectedProductTab(block) {
            return (block.items || [])[this.activeTabIndex(block)] || { config: {} };
        },
        tabTitle(tab) {
            return pickText(tab.title, this.activeLang, this.defaultLang);
        },
        // The active tab's products, through the same lookup a slider uses. The
        // tab's own config wins; the block's limit is the fallback.
        tabProducts(block) {
            const tab = this.selectedProductTab(block);
            const cfg = { ...tab.config, limit: tab.config.limit || block.config.limit || 8 };
            // Each tab keeps its own shuffled order, so flipping between tabs and back
            // shows the same arrangement rather than a fresh one each time.
            return this.blockProducts({ ...block, id: block.id + ':' + (tab.id || this.activeTabIndex(block)), config: cfg });
        },
        // Function refs from the v-for: plain property, never reactive.
        setTabEl(blockId, i, el) {
            if (!this._tabEls) this._tabEls = {};
            if (!this._tabEls[blockId]) this._tabEls[blockId] = [];
            this._tabEls[blockId][i] = el;
        },
        // Box of each block's active tab inside its strip. Written only when it
        // changed, so the updated() hook that calls this never loops.
        measureTabIndicators() {
            const els = this._tabEls || {};
            for (const blockId of Object.keys(els)) {
                const list = els[blockId].filter(Boolean);
                const i = Math.min(this.tabIdx[blockId] ?? 0, Math.max(list.length - 1, 0));
                const el = list[i];
                const strip = el && el.parentElement;
                if (!el || !strip || !el.isConnected) {
                    if (this.tabInd[blockId]) delete this.tabInd[blockId];
                    continue;
                }
                const next = {
                    left: el.offsetLeft, top: el.offsetTop, width: el.offsetWidth, height: el.offsetHeight,
                    total: strip.scrollWidth,
                };
                const cur = this.tabInd[blockId];
                if (!cur || ['left', 'top', 'width', 'height', 'total'].some(k => cur[k] !== next[k])) {
                    this.tabInd[blockId] = next;
                }
            }
        },
        // The active tab's paint: solid colour, two-colour gradient, or an image.
        activeTabBg(cfg) {
            if (cfg.active_bg_style === 'none') return {};
            const c1 = cfg.active_tab_color || '#212529';
            if (cfg.active_bg_style === 'image') {
                const img = this.pickImage(cfg.active_bg_image);
                if (img) return { backgroundImage: `url(${img})`, backgroundSize: 'cover', backgroundPosition: 'center' };
            }
            if (cfg.active_bg_style === 'gradient') {
                // Top edge is the active colour; it runs down into the end colour
                // (fading out when none is set).
                return { background: `linear-gradient(180deg, ${c1}, ${cfg.active_tab_color_2 || 'transparent'})` };
            }
            return { background: c1 };
        },
        // Where the sliding marker sits and what it looks like for this indicator.
        tabIndStyle(block) {
            const cfg = block.config;
            const pos = this.tabInd[block.id];
            const ind = cfg.active_indicator || 'underline';
            const color = cfg.active_tab_color || '#212529';
            const px = v => v + 'px';
            if (ind === 'underline') {
                return { left: px(pos.left), top: px(pos.top + pos.height - 2), width: px(pos.width), height: '2px', background: color };
            }
            const box = { left: px(pos.left), top: px(pos.top), width: px(pos.width), height: px(pos.height) };
            if (ind === 'fill') {
                return { ...box, ...this.activeTabBg(cfg), borderRadius: (cfg.tab_style || 'icon_top') === 'text' ? '999px' : this.r(12) + 'px' };
            }
            // outline: the SVG path draws the raised tab; the box only places it.
            return { ...box, left: px(pos.left - this.tabFoot), width: px(pos.width + 2 * this.tabFoot) };
        },
        // Raised tab outline: baseline in from the left, sweep up the side, round
        // the top corners, sweep back down into the baseline on the right.
        raisedTabPath(block) {
            const pos = this.tabInd[block.id];
            const f = this.tabFoot;
            const W = pos.width + 2 * f;
            const H = pos.height;
            const i = 0.75;                      // half the stroke, keeps it inside the box
            const r = Math.max(4, Math.min(14, pos.width / 2, (H - f) / 2));
            const y0 = H - i, x1 = f, x2 = W - f;
            return [
                `M 0 ${y0}`,
                `Q ${x1} ${y0} ${x1 + i} ${y0 - f}`,
                `L ${x1 + i} ${i + r}`,
                `Q ${x1 + i} ${i} ${x1 + i + r} ${i}`,
                `L ${x2 - i - r} ${i}`,
                `Q ${x2 - i} ${i} ${x2 - i} ${i + r}`,
                `L ${x2 - i} ${y0 - f}`,
                `Q ${x2 - i} ${y0} ${W} ${y0}`,
            ].join(' ');
        },
        // Stroke of an outlined tab and its baseline; the active colour when none is set.
        outlineColor(cfg) {
            return cfg.active_outline_color || cfg.active_tab_color || '#212529';
        },
        raisedTabFill(block) {
            const cfg = block.config;
            if (cfg.active_bg_style === 'gradient') return `url(#hb-tg-${block.id})`;
            if (cfg.active_bg_style === 'solid') return cfg.active_tab_color || '#212529';
            return 'none';   // hollow, or the clipped <image> underneath
        },
        // Baseline segments either side of the raised tab (outline).
        tabBaseStyle(block, side) {
            const pos = this.tabInd[block.id];
            const color = this.outlineColor(block.config);
            const y = pos.top + pos.height - 1.5;
            const foot = this.tabFoot;
            if (side === 'left') {
                return { left: 0, top: y + 'px', width: Math.max(pos.left - foot, 0) + 'px', background: color };
            }
            const start = pos.left + pos.width + foot;
            return { left: start + 'px', top: y + 'px', width: Math.max(pos.total - start, 0) + 'px', background: color };
        },
        tabStyle(block, i) {
            const cfg = block.config;
            const active = this.activeTabIndex(block) === i;
            const style = {};
            // An image behind the active tab has a chosen shape; every tab takes it so
            // the strip stays level and the marker matches the tab it slides to.
            if (['fill', 'outline'].includes(cfg.active_indicator) && cfg.active_bg_style === 'image') {
                style.aspectRatio = this.aspectCss(cfg.active_bg_image_aspect);
                style.justifyContent = 'center';
            }
            if (cfg.tab_text_color) style.color = cfg.tab_text_color;
            if (!active) return style;
            const ind = cfg.active_indicator || 'underline';
            if (cfg.active_tab_text_color) {
                // An explicit active title colour wins over every derived rule.
                style.color = cfg.active_tab_text_color;
            } else if (ind === 'fill' || (ind === 'outline' && cfg.active_bg_style !== 'none')) {
                // Painted background behind; the label keeps the text colour (white
                // when none is set) so it stays readable on the fill.
                style.color = cfg.tab_text_color || '#fff';
            } else if (cfg.active_tab_color) {
                style.color = cfg.active_tab_color;
            }
            return style;
        },
        aspectCss(map) {
            const v = (map && map[this.platform]) || '1:1';
            return String(v).replace(':', ' / ');
        },
        // Empty pick list = automatic: top-level categories by row_order, capped by limit.
        blockCategories(block) {
            const ids = (block.config.category_ids || []).map(Number);
            if (!ids.length) {
                return this.allCategories
                    .filter(c => !Number(c.parent_id))
                    .slice()
                    .sort((a, b) => (Number(a.row_order) || 0) - (Number(b.row_order) || 0))
                    .slice(0, this.autoLimit(block));
            }
            return ids
                .map(id => this.allCategories.find(c => Number(c.id) === id))
                .filter(Boolean);
        },
        // Every active descendant of a category, so picking a parent in the scope
        // previews the same set the resolver will return.
        categorySubtreeIds(rootId) {
            const ids = [Number(rootId)];
            for (let i = 0; i < ids.length; i += 1) {
                this.allCategories
                    .filter(c => Number(c.parent_id) === ids[i])
                    .forEach((c) => { if (!ids.includes(Number(c.id))) ids.push(Number(c.id)); });
            }
            return ids;
        },
        // The optional category/brand scope an ordering-only source can carry.
        // Mirrors HomeLayoutResolver::applySourceFilter so the preview does not
        // promise a list the live section will not show.
        applySourceFilter(list, cfg) {
            const type = cfg.filter_type;
            if (type !== 'category' && type !== 'brand') return list;

            let ids = (type === 'category' ? cfg.filter_category_ids : cfg.filter_brand_ids) || [];
            ids = ids.map(Number).filter(Boolean);
            if (!ids.length) return list;

            if (type === 'category') {
                const subtree = new Set();
                ids.forEach(id => this.categorySubtreeIds(id).forEach(s => subtree.add(s)));
                ids = [...subtree];
            }

            const column = type === 'category' ? 'category_id' : 'brand_id';
            if (cfg.filter_mode === 'exclude') {
                // A product with no brand at all is not one of the excluded brands.
                return list.filter(p => !p[column] || !ids.includes(Number(p[column])));
            }
            return list.filter(p => ids.includes(Number(p[column])));
        },
        blockProducts(block) {
            const cfg = block.config;
            const limit = cfg.limit || 8;
            let list = [];
            if (cfg.data_source === 'manual') {
                list = (cfg.manual_product_ids || [])
                    .map(id => this.allProducts.find(p => Number(p.id) === Number(id)))
                    .filter(Boolean);
            } else if (cfg.data_source === 'category') {
                const ids = new Set();
                (cfg.slider_category_ids || []).forEach(id => this.categorySubtreeIds(id).forEach(x => ids.add(x)));
                list = ids.size ? this.allProducts.filter(p => ids.has(Number(p.category_id))) : [];
            } else if (cfg.data_source === 'brand') {
                const ids = (cfg.brand_ids || []).map(Number);
                list = ids.length ? this.allProducts.filter(p => ids.includes(Number(p.brand_id))) : [];
            } else {
                list = this.applySourceFilter(this.allProducts.slice(), cfg);
                if (cfg.data_source === 'new_arrivals') {
                    list.sort((a, b) => String(b.created_at || '').localeCompare(String(a.created_at || '')) || (Number(b.id) - Number(a.id)));
                } else if (cfg.data_source === 'discounted') {
                    list = list.filter(p => Number(p.discounted_price) > 0 && Number(p.discounted_price) < Number(p.price));
                }
            }
            if (!list.length) {
                // fallback placeholders so the layout is still visible
                return Array.from({ length: Math.min(limit, 6) }, () => ({}));
            }
            /* Shuffle ONCE per block and keep that order until the products behind the
               block actually change. This method re-runs on every re-render — selecting
               a section, typing a title — and a fresh Math.random() each time made the
               row reshuffle on every click. The order is keyed on the ids so a changed
               source or limit still reshuffles, and turning the toggle off restores
               natural order. */
            if (cfg.shuffle_products) {
                const key = block.id + '|' + list.map(p => p.id).join(',') + '|' + limit;
                const cached = this._shuffleCache[block.id];
                if (!cached || cached.key !== key) {
                    this._shuffleCache[block.id] = { key, list: list.slice().sort(() => Math.random() - 0.5) };
                }
                list = this._shuffleCache[block.id].list;
            } else if (this._shuffleCache[block.id]) {
                delete this._shuffleCache[block.id];
            }
            return list.slice(0, limit);
        },
        productPriceText(p) {
            if (!p) return '';
            const sym = (this.$currency || '');
            const disc = Number(p.discounted_price ?? p.min_discounted) || 0;
            const min = Number(p.price ?? p.min_price) || 0;
            if (disc > 0) return sym + disc;
            if (min > 0) return sym + min;
            return '';
        },
        productMrpText(p) {
            if (!p) return '';
            const sym = (this.$currency || '');
            const disc = Number(p.discounted_price ?? p.min_discounted) || 0;
            const min = Number(p.price ?? p.min_price) || 0;
            if (disc > 0 && min > 0 && min !== disc) return sym + min;
            return '';
        },
        productWrapStyle(block) {
            const cfg = block.config;
            // Inner padding = top/bottom only. Side spacing (10px) lives on the
            // inner scroller so content scrolls edge to edge — only the first/last
            // item keeps the 10px inset.
            const style = { padding: (cfg.block_padding || 0) + 'px 0' };
            if (cfg.variant === 'with_background' && cfg.background_image) {
                const bg = this.pickImage(cfg.background_image);
                if (bg) {
                    style.backgroundImage = `url(${bg})`;
                    style.backgroundSize = 'cover';
                    style.backgroundPosition = 'center';
                    // Product slider reuses image_aspect; every other block type has a
                    // dedicated background ratio (bg_image_aspect).
                    style.aspectRatio = block.type === 'product_slider'
                        ? this.blockAspect(block)
                        : this.bgAspect(block);
                }
            } else if (cfg.variant === 'with_color' && cfg.background_color) {
                style.backgroundColor = cfg.background_color;
            }
            return style;
        },
        /** A list-layout slider on the web preview: one full-width column wastes the width. */
        isWebList(block) {
            // A tab body is a product slider; it takes the same two-up list on web.
            return ['product_slider', 'product_tabs'].includes(block.type)
                && block.layout === 'list' && this.platform === 'web';
        },
        productGridStyle(block) {
            const cfg = block.config;
            const gap = this.dev(cfg.product_grid_gap, 8, true) + 'px';
            const pad = this.sideInset();
            if (block.layout === 'grid') {
                return { display: 'grid', gridTemplateColumns: `repeat(${this.dev(cfg.grid_columns, 2)}, 1fr)`, gap, ...pad };
            }
            // List stays one row per product on a phone; the web layout has room for two.
            if (this.isWebList(block)) {
                return { display: 'grid', gridTemplateColumns: 'repeat(2, 1fr)', gap, ...pad };
            }
            return { gap, ...pad };
        },

        sideInset() {
            return this.platform === 'web'
                ? {}
                : { paddingLeft: '10px', paddingRight: '10px' };
        },
        // Resolve a per-platform numeric map ({app,web,tablet}) to the active device.
        dev(map, fallback, allowZero = false) {
            if (!map || typeof map !== 'object') return fallback;
            const v = Number(map[this.platform]);
            if (Number.isNaN(v)) return fallback;
            return allowZero ? (v >= 0 ? v : fallback) : (v > 0 ? v : fallback);
        },
        catContainerStyle(block) {
            const gap = this.dev(block.config.category_gap, 8, true) + 'px';
            if (block.layout === 'grid') {
                return { display: 'grid', gridTemplateColumns: `repeat(${this.dev(block.config.grid_columns, 4)}, 1fr)`, gap };
            }
            return { gap };
        },
        catItemStyle(block) {
            // Circular ignores radius (stays a circle via the .circle class).
            if (block.layout === 'circular') return {};
            return { borderRadius: this.r(this.dev(block.config.category_radius, 12, true)) + 'px' };
        },
        brandItemStyle(block) {
            if (block.layout === 'circular') return {};
            return { borderRadius: this.r(this.dev(block.config.brand_radius, 8, true)) + 'px' };
        },
        brandListStyle(block) {
            const gap = this.dev(block.config.brand_gap, 8, true) + 'px';
            if (block.layout === 'grid') {
                return { display: 'grid', gridTemplateColumns: `repeat(${this.dev(block.config.grid_columns, 4)}, 1fr)`, gap };
            }
            return { gap };
        },
        gridBannerStyle(block) {
            const gap = this.dev(block.config.grid_gap, 8, true);
            const cols = this.dev(block.config.grid_columns, 2);
            // Horizontal scroll: fixed rows, banners flow into columns that scroll sideways.
            const pad = this.sideInset();
            if (block.config.grid_layout_type === 'scroll') {
                const rows = this.dev(block.config.grid_rows, 1);
                return {
                    display: 'grid',
                    gridAutoFlow: 'column',
                    gridTemplateRows: `repeat(${rows}, 1fr)`,
                    gridAutoColumns: `calc((100% - ${(cols - 1) * gap}px) / ${cols})`,
                    gap: gap + 'px',
                    overflowX: 'auto',
                    ...pad,
                };
            }
            return {
                gridTemplateColumns: `repeat(${cols}, 1fr)`,
                gap: gap + 'px',
                ...pad,
            };
        },
        // Placeholder tile count: scroll shows a couple of screens' worth so the
        // horizontal overflow is visible; grid shows a single row.
        gridPlaceholderCount(block) {
            const cols = this.dev(block.config.grid_columns, 2);
            if (block.config.grid_layout_type === 'scroll') {
                return cols * this.dev(block.config.grid_rows, 1) * 2;
            }
            return cols;
        },
        // Mirror Flutter's _gradientFrom: dark (-14% L) → light (+12% L), top to bottom.
        hexToHsl(hex) {
            const m = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex);
            if (!m) return null;
            let r = parseInt(m[1], 16) / 255;
            let g = parseInt(m[2], 16) / 255;
            let b = parseInt(m[3], 16) / 255;
            const max = Math.max(r, g, b), min = Math.min(r, g, b);
            let h, s;
            const l = (max + min) / 2;
            if (max === min) {
                h = s = 0;
            } else {
                const d = max - min;
                s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
                switch (max) {
                    case r: h = ((g - b) / d + (g < b ? 6 : 0)) / 6; break;
                    case g: h = ((b - r) / d + 2) / 6; break;
                    default: h = ((r - g) / d + 4) / 6;
                }
            }
            return { h: Math.round(h * 360), s: Math.round(s * 100), l: Math.round(l * 100) };
        },
        colorToGradient(color) {
            const hsl = this.hexToHsl(color);
            if (!hsl) return color;
            const darkL  = Math.max(0,   hsl.l - 14);
            const lightL = Math.min(100, hsl.l + 12);
            const dark  = `hsl(${hsl.h}, ${hsl.s}%, ${darkL}%)`;
            const light = `hsl(${hsl.h}, ${hsl.s}%, ${lightL}%)`;
            return `linear-gradient(to bottom, ${dark}, ${light})`;
        },
    },
};
</script>

<style scoped>
.hb-preview-wrap {
    /* Shared with .hb-device-wrap: the toolbar uses it to take the device's width. */
    --hb-avail-h: calc(100vh - 300px);
    width: 100%;
    max-width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    /* The preview is a picture of the app, not a document: text in it is never
       something to select, and images are never something to drag out. Without
       this every drag-scroll highlights the text it passes over, and grabbing a
       banner lifts a ghost image instead of scrolling the row. */
    user-select: none;
    -webkit-user-select: none;
}
.hb-preview-wrap img {
    -webkit-user-drag: none;
    user-drag: none;
    pointer-events: none;
    width: fit-content;   /* hug the device so the column doesn't reserve empty space */
    max-width: 100%;
    margin: 0 auto;
}

.hb-preview-toolbar {
    margin-bottom: .9rem;
    width: 100%;
    max-width: 100%;
    display: flex;
    flex-wrap: nowrap;                /* always one line */
    align-items: center;
    justify-content: space-between;   /* device tabs at the device's left edge, light / dark at its right edge */
    gap: 8px;
    transition: width .25s ease;
}
/* Same width as the device below it (see .hb-device.is-app / .is-tablet), so both ends line up. */
.hb-preview-toolbar.is-app { width: min(320px, calc(var(--hb-avail-h) * 0.47)); }
.hb-preview-toolbar.is-tablet { width: min(440px, calc(var(--hb-avail-h) * 0.75)); }
.hb-preview-toolbar > .hb-dev-seg { flex: none; }
/* Icon-only buttons (names in aria-label for screen readers) */
.hb-preview-toolbar .hb-dev-seg button { padding-left: 10px; padding-right: 10px; }
/* Phone | Tablet | Web segmented control (same look as the editor top bar). */
.hb-dev-seg {
    display: inline-flex;
    gap: 2px;
    padding: 3px;
    border: 1px solid var(--ui-border);
    border-radius: 10px;
    background: var(--ui-surface-muted);
}
.hb-dev-seg button {
    height: 30px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 0 12px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: var(--ui-text-muted);
    font-size: 12.5px;
    font-weight: 600;
}
.hb-dev-seg button.is-on {
    background: var(--ui-surface);
    color: var(--theme-primary-500);
    box-shadow: 0 1px 2px rgba(16, 24, 40, .08), 0 0 0 1px var(--ui-border);
}

/* ---- Device mockups: fixed proportions, sized to the window, content scrolls inside ---- */
.hb-device-wrap {
    --hb-avail-h: calc(100vh - 300px);
    display: flex;
    flex-direction: column;
    align-items: center;
    max-width: 100%;
}
.hb-device {
    position: relative;
    max-width: 100%;
    background: #16181d;
    box-shadow: 0 0 0 1px rgba(0, 0, 0, .35), 0 16px 36px rgba(15, 23, 42, .22);
    transition: width .25s ease;
}
/* The app's cart bar and bottom menu (preview only): whole-screen effects end above them. */
.hb-device.is-app .hb-screen-body { min-height: 100%; }
.hb-app-bottom { position: sticky; bottom: 0; height: 0; z-index: 20; pointer-events: none; }
.hb-app-nav {
    position: absolute; left: 8px; right: 8px; bottom: 14px; height: 40px; border-radius: 16px;
    display: flex; justify-content: space-around; align-items: center;
    background: #fff; color: #6b7280; box-shadow: 0 2px 10px rgba(15, 23, 42, .18);
}
.hb-app-nav span { display: flex; flex-direction: column; align-items: center; gap: 1px; font-size: 7px; line-height: 1; }
.hb-app-nav span.is-on { color: #2563eb; font-weight: 700; }
.hb-app-spin {
    position: absolute; bottom: 96px; width: 34px; height: 34px; border-radius: 50%; z-index: 1;
    border: 3px solid #5b3a12; box-shadow: 0 2px 8px rgba(15, 23, 42, .35); display: flex; align-items: center; justify-content: center;
}
.hb-app-spin.is-right { right: 8px; }
.hb-app-spin.is-left { left: 8px; }
.hb-app-spin-hub { width: 9px; height: 9px; border-radius: 50%; background: #fff; box-shadow: 0 0 0 2px #5b3a12; }
.hb-app-cartbar {
    position: absolute; right: 8px; bottom: 60px; height: 30px; padding: 0 8px 0 4px; border-radius: 15px;
    display: flex; align-items: center; gap: 8px; background: #2563eb; color: #fff;
}
.hb-cta-pulse { animation: hb-cta-pulse 1.6s ease-in-out infinite; }
.hb-cta-bounce { animation: hb-cta-bounce 1.4s ease-in-out infinite; }
@keyframes hb-cta-pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.12); } }
@keyframes hb-cta-bounce { 0%, 55%, 100% { transform: translateY(0); } 25% { transform: translateY(-4px); } 40% { transform: translateY(-1px); } }
.hb-cta-shake { animation: hb-cta-shake 2s ease-in-out infinite; }
.hb-cta-wiggle { animation: hb-cta-wiggle 1.8s ease-in-out infinite; }
.hb-cta-heartbeat { animation: hb-cta-heartbeat 1.5s ease-in-out infinite; }
.hb-cta-glow { animation: hb-cta-glow 1.8s ease-out infinite; }
.hb-cta-float { animation: hb-cta-float 2.4s ease-in-out infinite; }
@keyframes hb-cta-shake { 0%, 70%, 100% { transform: translateX(0); } 75% { transform: translateX(-3px); } 80% { transform: translateX(3px); } 85% { transform: translateX(-3px); } 90% { transform: translateX(3px); } 95% { transform: translateX(-1px); } }
@keyframes hb-cta-wiggle { 0%, 60%, 100% { transform: rotate(0); } 70% { transform: rotate(-8deg); } 80% { transform: rotate(8deg); } 90% { transform: rotate(-4deg); } }
@keyframes hb-cta-heartbeat { 0%, 60%, 100% { transform: scale(1); } 15% { transform: scale(1.14); } 30% { transform: scale(1); } 45% { transform: scale(1.1); } }
@keyframes hb-cta-glow { 0% { box-shadow: 0 0 0 0 rgba(37, 99, 235, .55); } 70%, 100% { box-shadow: 0 0 0 9px rgba(37, 99, 235, 0); } }
@keyframes hb-cta-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-3px); } }
@media (prefers-reduced-motion: reduce) { .hb-cta-pulse, .hb-cta-bounce, .hb-cta-shake, .hb-cta-wiggle, .hb-cta-heartbeat, .hb-cta-glow, .hb-cta-float { animation: none; } }
.hb-app-cartbar-img { width: 22px; height: 22px; border-radius: 50%; background: #fff; }
.hb-device-screen.is-dark .hb-app-nav { background: #1f2937; color: #9ca3af; }

.hb-fx-screen { position: sticky; top: 0; height: 0; z-index: 15; pointer-events: none; }
.hb-fx-screen > div { position: relative; }
.hb-device-screen {
    position: relative;
    width: 100%;
    height: 100%;
    background: #fff;
    /* The screen is the customer app, not the panel: don't inherit the panel's (dark-theme) text colour. */
    color: #111827;
    overflow-y: auto;
    overflow-x: hidden;
}

/* ----- Dark preview (the customer app in its dark theme) ----- */
.hb-device-screen.is-dark { background: #0f1012; color: #e6e8ec; }
.hb-device-screen.is-dark .hb-prev-product,
.hb-device-screen.is-dark .hb-prev-seller { background: #1a1c20; border-color: #2c2f35; }
.hb-device-screen.is-dark .hb-prev-product-img,
.hb-device-screen.is-dark .hb-prev-brand-img,
.hb-device-screen.is-dark .hb-prev-seller-logo,
.hb-device-screen.is-dark .hb-ph,
.hb-device-screen.is-dark .hb-prev-banner-slide,
.hb-device-screen.is-dark .hb-prev-tile,
.hb-device-screen.is-dark .hb-prev-tab-icon { background: #22252a; border-color: #2c2f35; }
.hb-device-screen.is-dark .hb-pp-final,
.hb-device-screen.is-dark .hb-prev-seller-meta small,
.hb-device-screen.is-dark .hb-prev-tab.active { color: #f2f3f5; }
.hb-device-screen.is-dark .hb-app-search,
.hb-device-screen.is-dark .hb-app-scan,
.hb-device-screen.is-dark .hb-web-search { background: #1f2125; color: #b9bdc6; box-shadow: none; }
.hb-device-screen.is-dark .hb-mod-chip.active,
.hb-device-screen.is-dark .hb-web-mod.active { background: #1f2125; color: #f2f3f5; }
.hb-device-screen.is-dark .hb-preview-empty { color: #8b9099; }

/* Dark admin theme: outline the dark device so it doesn't vanish into the page. */
body.theme-dark .hb-device {
    box-shadow: 0 0 0 1px #4b5563, 0 16px 36px rgba(0, 0, 0, .55);
}

/* A frame never gets wider than its column on small screens. */
.hb-device.is-app,
.hb-device.is-tablet { max-width: 100%; }

/* Phone: ~9 : 19.5, rounded, dynamic island, side buttons, home bar. */
.hb-device.is-app {
    width: min(320px, calc(var(--hb-avail-h) * 0.47));
    aspect-ratio: 9 / 19.5;
    padding: 5px;
    border-radius: 40px;
}
.hb-device.is-app .hb-device-screen { border-radius: 35px; padding-top: 0; }
/* The header colour runs to the top edge of the screen; its status bar keeps clear of the island. */
.hb-device.is-app .hb-app-header {
    padding-top: calc(.5rem + 8px);
    border-top-left-radius: 35px;
    border-top-right-radius: 35px;
}
.hb-dev-island {
    position: absolute;
    top: 14px;
    left: 50%;
    width: 30%;
    height: 22px;
    transform: translateX(-50%);
    background: #050607;
    border-radius: 999px;
    z-index: 20;
    pointer-events: none;
}
.hb-dev-btn { position: absolute; width: 3px; background: #2a2e35; border-radius: 2px; }
.hb-dev-btn.is-power { right: -3px; top: 22%; height: 9%; }
.hb-dev-btn.is-vol1 { left: -3px; top: 18%; height: 6%; }
.hb-dev-btn.is-vol2 { left: -3px; top: 26%; height: 6%; }
.hb-dev-home {
    position: absolute;
    bottom: 16px;
    left: 50%;
    width: 34%;
    height: 4px;
    transform: translateX(-50%);
    background: rgba(17, 24, 39, .55);
    border-radius: 999px;
    z-index: 20;
    pointer-events: none;
}

/* Tablet: 3 : 4 portrait, even bezel, front camera. */
.hb-device.is-tablet {
    width: min(440px, calc(var(--hb-avail-h) * 0.75));
    aspect-ratio: 3 / 4;
    padding: 7px;
    border-radius: 22px;
}
.hb-device.is-tablet .hb-device-screen { border-radius: 16px; padding-top: 0; }
.hb-device.is-tablet .hb-app-header {
    padding-top: calc(.5rem + 10px);
    border-top-left-radius: 16px;
    border-top-right-radius: 16px;
}
.hb-device.is-tablet .hb-dev-home { bottom: 12px; width: 22%; background: rgba(17, 24, 39, .45); }
.hb-dev-cam {
    position: absolute;
    top: 14px;
    left: 50%;
    width: 6px;
    height: 6px;
    transform: translateX(-50%);
    border-radius: 50%;
    background: radial-gradient(circle at 35% 35%, #6b7280, #111317 70%);
    z-index: 20;
    pointer-events: none;
}

/* Web: a browser window in a thin dark frame (like the phone/tablet), as wide and tall as the column allows. */
.hb-device-wrap.is-web { width: 100%; }
.hb-device.is-web {
    width: 100%;
    height: calc(100vh - 290px);
    min-height: 420px;
    padding: 6px;
    border-radius: 16px;
}
.hb-device.is-web .hb-device-screen { border-radius: 10px; }
.hb-browser-bar {
    position: sticky;
    top: 0;
    z-index: 10;
    display: flex;
    align-items: center;
    gap: 12px;
    height: 36px;
    padding: 0 12px;
    background: #eef0f3;
    border-bottom: 1px solid #dde1e6;
    border-top-left-radius: 10px;
    border-top-right-radius: 10px;
}
.hb-browser-dots { display: inline-flex; gap: 6px; flex: 0 0 auto; }
.hb-browser-nav { display: inline-flex; align-items: center; gap: 10px; color: #6b7280; flex: 0 0 auto; }
.hb-browser-nav.is-ghost { visibility: hidden; }
.hb-browser-dots i { width: 10px; height: 10px; border-radius: 50%; background: #ff5f57; }
.hb-browser-dots i:nth-child(2) { background: #febc2e; }
.hb-browser-dots i:nth-child(3) { background: #28c840; }
.hb-browser-url {
    flex: 1;
    max-width: 420px;
    margin: 0 auto;
    height: 24px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    background: #fff;
    border: 1px solid #dde1e6;
    border-radius: 999px;
    font-size: 11.5px;
    color: #4b5563;
    font-weight: 600;
}
.hb-preview-note {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    margin-top: .6rem;
    font-size: .72rem;
    color: #98a2b3;
    text-align: center;
}
.hb-preview-note svg { flex-shrink: 0; }


.hb-app-header {
    position: sticky;
    top: 0;
    z-index: 9;
    padding: .5rem .65rem .25rem;
    transition: background .2s, box-shadow .2s;
}

.hb-device.is-web .hb-app-header {
    top: 36px;
    border-top-left-radius: 0;
    border-top-right-radius: 0;
}

.hb-app-header.is-scrolled {
    box-shadow: 0 3px 10px rgba(0, 0, 0, .08);
}

.hb-device-screen.is-dark .hb-app-header.is-scrolled {
    box-shadow: 0 3px 10px rgba(0, 0, 0, .45);
}

.hb-app-pagebar {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 4px 4px 8px;
    font-size: .72rem;
    border-bottom: 1px solid #eee;
    border-bottom-color: color-mix(in srgb, currentColor 18%, transparent);
}

.hb-pagebar-logo { flex: none; width: 18px; height: 18px; margin: 0 !important; border-radius: 5px; object-fit: cover; }
.hb-pagebar-icons { margin-left: auto; flex: none; display: inline-flex; align-items: center; gap: 9px; padding-right: 2px; }
.hb-pagebar-cart { position: relative; display: inline-flex; }
.hb-pagebar-cart i {
    position: absolute; top: -5px; right: -6px; min-width: 11px; height: 11px; padding: 0 2px; border-radius: 6px;
    background: #e53935; color: #fff; font-size: .42rem; font-style: normal; font-weight: 700; line-height: 11px; text-align: center;
}
/* Store page on the website: the coloured title band below the site header */
.hb-web-pageband {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 -.65rem -.25rem; /* full width, flush with the header's edges */
    padding: 10px 14px;
    border-top: 1px solid color-mix(in srgb, currentColor 14%, transparent);
    font-size: .8rem;
}
.hb-web-pageband { position: relative; justify-content: center; padding-inline: 70px; }
.hb-web-pageband strong { flex: 0 1 auto; min-width: 0; font-weight: 800; }
.hb-web-pageband .hb-pagebar-icons { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); }
.hb-web-pageband .hb-pagebar-logo { width: 22px; height: 22px; }

.hb-app-statusbar {
    display: flex;
    justify-content: space-between;
    font-size: .58rem;
    font-weight: 700;
    color: inherit;
    padding: 2px 4px 6px;
}

.hb-app-status-right {
    display: inline-flex;
    align-items: center;
}

/* ----- Website header (web preview) ----- */
.hb-web-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 4px 6px 8px;
    min-width: 0;
}
.hb-web-brand { flex: none; display: inline-flex; align-items: center; max-width: 90px; }
.hb-web-brand img { max-height: 22px; max-width: 90px; object-fit: contain; }
.hb-web-brand strong { font-size: .8rem; font-weight: 800; color: inherit; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.hb-web-sep { flex: none; width: 1px; height: 20px; background: color-mix(in srgb, currentColor 22%, transparent); }
.hb-web-loc { flex: 0 1 150px; display: inline-flex; align-items: center; gap: 5px; min-width: 0; color: inherit; }
.hb-web-loc-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.15; }
.hb-web-loc-text strong { font-size: .62rem; font-weight: 800; color: inherit; }
.hb-web-loc-text small { display: inline-flex; align-items: center; gap: 2px; font-size: .5rem; color: inherit; opacity: .8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.hb-web-search {
    flex: 1 1 auto;
    min-width: 38%;
    display: flex;
    align-items: center;
    gap: 6px;
    height: 28px;
    padding: 0 10px;
    border-radius: 8px;
    background: #f3f4f6;
    color: #6b7280;
    font-size: .6rem;
    box-shadow: 0 1px 2px rgba(0, 0, 0, .06);
}
.hb-web-search > span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* Search placeholder: optional fixed prefix + the rotating suggestion (slides up) */
.hb-search-ph { display: flex; align-items: baseline; gap: 4px; min-width: 0; overflow: hidden; }
.hb-search-prefix { flex: none; opacity: .7; white-space: nowrap; }
.hb-search-roll { position: relative; display: inline-block; min-width: 0; overflow: hidden; }
.hb-search-word { display: inline-block; max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; vertical-align: bottom; font-weight: 600; color: #374151; }
.hb-device-screen.is-dark .hb-search-word { color: #d6d9de; }
.hb-roll-enter-active, .hb-roll-leave-active { transition: transform .32s ease, opacity .32s ease; }
.hb-roll-enter-from { transform: translateY(70%); opacity: 0; }
.hb-roll-leave-to { transform: translateY(-70%); opacity: 0; }
@media (prefers-reduced-motion: reduce) {
    .hb-roll-enter-active, .hb-roll-leave-active { transition: none; }
}
.hb-web-mods { flex: 0 1 auto; min-width: 0; display: inline-flex; gap: 5px; overflow-x: auto; scrollbar-width: none; cursor: grab; }
.hb-web-mods:active { cursor: grabbing; }
.hb-web-mods::-webkit-scrollbar { display: none; }
/* More modules than fit: they scroll, and the last one fades out instead of being cut off. */
.hb-web-mods { -webkit-mask-image: linear-gradient(to right, #000 calc(100% - 22px), transparent); mask-image: linear-gradient(to right, #000 calc(100% - 22px), transparent); padding-right: 14px; }
.hb-web-mod { flex: none; }
.hb-web-mod {
    display: inline-flex;
    align-items: center;
    height: 24px;
    padding: 0 10px;
    border-radius: 7px;
    font-size: .56rem;
    font-weight: 700;
    color: inherit;
    background: color-mix(in srgb, #000 12%, transparent);
    white-space: nowrap;
    cursor: inherit;
    user-select: none;
}
.hb-web-mod.active { background: #fff; color: #222; box-shadow: 0 1px 3px rgba(0, 0, 0, .12); }
.hb-web-icon { flex: none; color: inherit; }
.hb-web-login-text { white-space: nowrap; }
.hb-web-login { flex: none; display: inline-flex; align-items: center; gap: 4px; font-size: .62rem; font-weight: 700; color: inherit; white-space: nowrap; }

/* The website header follows the width of the preview, like the real site: the preview can sit in a narrow column
   (a phone-sized panel), where one row of logo, address, search, modules, cart and login used to overlap.
   Narrow: the search drops to its own row under logo, address, cart and login, and the modules to a third row.
   Very narrow: separators and the address text go, and Login keeps only its icon. */
.hb-device.is-web .hb-app-header { container: hbweb / inline-size; }
@container hbweb (max-width: 640px) {
    .hb-web-head { flex-wrap: wrap; row-gap: 6px; }
    .hb-web-sep { display: none; }
    .hb-web-loc { flex: 1 1 0; }
    .hb-web-search { order: 5; flex: 1 1 100%; min-width: 0; }
    .hb-web-mods { order: 6; flex: 1 1 100%; }
}
/* Product grids in a narrow website preview: the products stay on ONE row, as set (no wrapping onto a second row), each
   tile keeps a minimum width (96px) so it never shrinks to a thin strip, the row scrolls sideways when it does not fit,
   and the tile image is lower (4:3) to save height. */
.hb-device.is-web .hb-device-screen { container: hbwebscreen / inline-size; }
@container hbwebscreen (max-width: 640px) {
    .hb-prev-products.lay-grid { grid-auto-flow: column; grid-template-columns: none !important; grid-auto-columns: minmax(96px, 1fr); overflow-x: auto; }
    .hb-prev-products.lay-grid .hb-prev-product-img { aspect-ratio: 4 / 3; }
}
@container hbweb (max-width: 380px) {
    .hb-web-loc { display: none; }
    .hb-web-brand { flex: 1 1 auto; }
    .hb-web-login-text { display: none; }
}

.hb-web-cats {
    display: flex;
    gap: 6px;
    padding: 2px 6px 6px;
    overflow-x: auto;
    scrollbar-width: none;
}
.hb-web-cats::-webkit-scrollbar { display: none; }
.hb-web-cat {
    flex: none;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    min-width: 46px;
    padding: 3px 6px;
    border: 1.5px solid transparent;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    cursor: pointer;
}
.hb-web-cat.active { border-color: currentColor; background: color-mix(in srgb, #fff 35%, transparent); }
.hb-web-cat-icon { width: 20px; height: 20px; display: flex; align-items: center; justify-content: center; font-size: .6rem; font-weight: 800; }
.hb-web-cat-icon img { width: 100%; height: 100%; object-fit: contain; }
.hb-web-cat small { font-size: .55rem; font-weight: 600; color: inherit; white-space: nowrap; max-width: 70px; overflow: hidden; text-overflow: ellipsis; }

.hb-mod-rail {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding: 0 2px 8px;
    scrollbar-width: none;
    transition: max-height .25s ease, opacity .2s ease, padding .25s ease, margin .25s ease;
    max-height: 40px;
}
.hb-mod-rail::-webkit-scrollbar { display: none; }

/* In mobile and tablet app preview, module switcher collapses away on scroll
   so location + search + category rail remain sticky at the top, matching mobile app behaviour */
.hb-device:not(.is-web) .hb-app-header.is-scrolled .hb-mod-rail {
    max-height: 0;
    opacity: 0;
    padding-top: 0;
    padding-bottom: 0;
    margin-top: 0;
    margin-bottom: 0;
    pointer-events: none;
}

/* Module chips: showcase only (not clickable). Active = solid white; others = translucent on the header colour. */
.hb-mod-chip {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    height: 26px;
    padding: 0 10px 0 6px;
    border-radius: 9px;
    font-size: .62rem;
    font-weight: 700;
    color: inherit;
    background: color-mix(in srgb, #fff 22%, transparent);
    white-space: nowrap;
    cursor: default;
    user-select: none;
}
.hb-mod-chip img, .hb-mod-img { width: 16px; height: 16px; object-fit: contain; flex: none; }
/* Module icon as a single-colour shape (colour set inline: header background on the active chip) */
.hb-mod-icon {
    flex: none;
    width: 16px;
    height: 16px;
    -webkit-mask: var(--hb-icon) center / contain no-repeat;
    mask: var(--hb-icon) center / contain no-repeat;
}
.hb-web-mod { gap: 5px; }
.hb-web-mod .hb-mod-icon, .hb-web-mod .hb-mod-img { width: 13px; height: 13px; }
.hb-mod-chip.active {
    background: #fff;
    color: #2b2b2b;
    box-shadow: 0 2px 6px rgba(0, 0, 0, .12);
}

.hb-app-loc-row {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 2px 8px;
}
.hb-app-loc-pin {
    flex: none;
    width: 28px;
    height: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    color: inherit;
    background: color-mix(in srgb, #fff 22%, transparent);
}
.hb-app-loc-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
.hb-app-loc-text strong { display: inline-flex; align-items: center; gap: 3px; font-size: .74rem; font-weight: 800; color: inherit; }
.hb-app-loc-text small { font-size: .58rem; color: inherit; opacity: .8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.hb-app-sub {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-left: auto;
    max-width: 55%;
    padding: 3px 9px 3px 3px;
    border-radius: 999px;
    background: #111;
    color: #fff;
    border: 1px solid rgba(255, 255, 255, .18);
    font-size: .62rem;
    font-weight: 800;
}
.hb-app-sub-icon {
    flex: none;
    width: 17px;
    height: 17px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: #fff;
    color: #111;
}
.hb-app-sub-name { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.hb-app-search-row {
    display: flex;
    align-items: stretch;
    gap: 6px;
    margin: 0 0 8px;
}
.hb-app-search-row .hb-app-search { flex: 1 1 auto; min-width: 0; margin: 0; }
.hb-app-scan {
    flex: none;
    width: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: #fff;
    color: #222;
    box-shadow: 0 1px 2px rgba(0, 0, 0, .08);
}

.hb-app-search {
    display: flex;
    align-items: center;
    gap: 6px;
    background: #fff;
    border-radius: 8px;
    padding: 6px 10px;
    margin: 0 0 8px;
    font-size: .68rem;
    color: #555;
    box-shadow: 0 1px 2px rgba(0, 0, 0, .08);
}

.hb-app-search .fa-microphone {
    color: #777;
}

.hb-cat-rail {
    display: flex;
    flex-wrap: nowrap;
    gap: .4rem;
    padding: .3rem 0 .25rem;
    overflow-x: auto;
}

.hb-cat-pill {
    position: relative;
    flex: none;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    border: 0;
    background: transparent;
    color: inherit;
    /* Grows with the name up to 64px; a longer name is cut to one line with "...", not wrapped over several lines. */
    min-width: 42px;
    max-width: 64px;
    padding-bottom: 5px;
    cursor: pointer;
}
/* Active indicator spans the whole tab at the bottom of the header rail,
   not just under the category name. */
.hb-cat-pill.active::after {
    content: '';
    position: absolute;
    left: 3px;
    right: 3px;
    bottom: 0;
    height: 2px;
    background: currentColor;
    border-radius: 2px;
}

.hb-cat-pill-icon {
    width: 22px;
    height: 22px;
    color: inherit;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    text-transform: uppercase;
    overflow: hidden;
}

.hb-cat-pill-icon img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.hb-cat-pill small {
    font-size: .5rem;
    line-height: 1.05;
    color: inherit;
    text-align: center;
    font-weight: 600;
    max-width: 100%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.hb-cat-pill.active small {
    font-weight: 800;
}

.hb-prev-cat.clickable {
    cursor: pointer;
}

.hb-preview-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    color: #ced4da;
    padding: 4rem 1rem;
}

.hb-preview-empty i {
    font-size: 2.5rem;
}

.hb-prev-section {
    position: relative;
}

.hb-ph {
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f1f3f5;
    color: #ced4da;
    width: 100%;
    height: 100%;
    min-height: 60px;
}

.hb-ph-banner {
    height: 130px;
    font-size: 1.5rem;
}

.hb-prev-title-img img {
    width: 100%;
    display: block;
}

/* Banner carousel track */
.hb-prev-banner-viewport {
    overflow: hidden;
    width: 100%;
}

.hb-prev-banner-track {
    display: flex;
    transition: transform .4s ease;
}

.hb-prev-banner-slide {
    position: relative;
    overflow: hidden;
    aspect-ratio: 16 / 7;
    background: #f1f3f5;
    transition: transform .3s ease, opacity .3s ease;
}

.hb-prev-banner-slide img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

/* WEB preview: wider banner box, but images fill it (cover) so a set height
   grows the image instead of leaving gray letterbox bands. */
.hb-device.is-web .hb-prev-banner-slide {
    aspect-ratio: 32 / 9;
}

.hb-prev-banner-slide .hb-ph {
    height: 100%;
}

/* card + spotlight: raised cards (radius comes from the section setting) */
.hb-prev-banner.style-card .hb-prev-banner-slide,
.hb-prev-banner.style-spotlight .hb-prev-banner-slide {
    box-shadow: 0 4px 14px rgba(0, 0, 0, .15);
}

/* spotlight: side slides shrink + dim */
.hb-prev-banner.style-spotlight .hb-prev-banner-slide:not(.active) {
    transform: scale(.86);
    opacity: .55;
}

/* story: tall portrait slides */
.hb-prev-banner.style-story .hb-prev-banner-slide {
    aspect-ratio: 9 / 16;
    max-height: 260px;
}

.hb-prev-story-bars {
    display: flex;
    gap: 4px;
    padding: 6px 8px;
}

.hb-prev-story-bars span {
    flex: 1;
    height: 3px;
    border-radius: 2px;
    background: #dee2e6;
}

.hb-prev-story-bars span.on {
    background: #212529;
}

.hb-prev-dots {
    display: flex;
    gap: 4px;
    justify-content: center;
    padding: 6px 0;
}

.hb-prev-dots span {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #dee2e6;
}

.hb-prev-dots span.on {
    background: #212529;
    width: 14px;
    border-radius: 3px;
}

.hb-prev-grid {
    display: grid;
}

.hb-prev-tile {
    aspect-ratio: 1 / 1;
    overflow: hidden;
    background: #f1f3f5;
}

.hb-prev-tile img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.hb-prev-cats {
    display: flex;
    flex-wrap: wrap;
    padding: .25rem 0;
}

.hb-prev-cats.cat-horizontal,
.hb-prev-cats.cat-circular {
    flex-wrap: nowrap;
    overflow-x: auto;
}

.hb-prev-cat {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 3px;
    flex: none;
    text-align: center;
}

.hb-prev-cat-img {
    width: 48px;
    height: 48px;
    border-radius: .5rem;
    background: color-mix(in srgb, var(--theme-primary-500) 10%, transparent);
    color: var(--theme-primary-500);
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    font-weight: 700;
}

.hb-prev-cat-img.circle {
    border-radius: 50%;
}

.hb-prev-cat-img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.hb-prev-cat small {
    font-size: .62rem;
    line-height: 1.1;
}

.hb-prev-hint,
.hb-prev-sec-title {
    font-size: .8rem;
}

.hb-prev-sec-title {
    font-weight: 700;
    padding: .25rem .25rem .5rem;
}

.hb-prev-hint {
    color: #adb5bd;
    padding: 1rem;
}

/* product_tabs: the menu strip above the products. The active tab is marked by
   one absolutely positioned marker (.hb-prev-tab-ind) that slides to whichever
   tab is chosen — underline bar, filled block, or a raised outline/folder tab
   joined to a baseline (.hb-prev-tab-base). Colours come from the block config;
   the greys below are the defaults. */
.hb-prev-tabs {
    position: relative;
    display: flex;
    gap: .6rem;
    overflow-x: auto;
    padding-bottom: .3rem;
    margin-bottom: .3rem;
    scrollbar-width: none;
}
.hb-prev-tabs::-webkit-scrollbar { display: none; }
.hb-prev-tab {
    position: relative;
    z-index: 1;
    flex: 0 0 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: .3rem;
    cursor: pointer;
    color: #6c757d;
    font-size: .66rem;
    padding: .15rem .3rem .3rem;
    /* Fixed width: a long title wraps onto a second line instead of stretching the tab. */
    width: 64px;
    text-align: center;
    transition: color .2s;
}
.hb-prev-tab-label {
    display: block;
    width: 100%;
    white-space: normal;
    overflow-wrap: break-word;
    line-height: 1.15;
}
/* Text-only tabs size to their label, wrapping past a sensible width. */
.hb-prev-tabs.tabs-text .hb-prev-tab { width: auto; max-width: 84px; }
.hb-prev-tab.active { color: #212529; font-weight: 700; }
.hb-prev-tab-icon {
    width: 26px;
    overflow: hidden;
    border-radius: 8px;
    background: #f5f6f8;
    display: flex; align-items: center; justify-content: center;
}
.hb-prev-tab-icon img { width: 100%; height: 100%; object-fit: cover; }
.hb-prev-tabs.tabs-text .hb-prev-tab { padding: .3rem .5rem; }
.hb-prev-tab-ind, .hb-prev-tab-base {
    position: absolute;
    pointer-events: none;
    box-sizing: border-box;
    transition: left .25s ease, width .25s ease, top .25s ease, height .25s ease;
}
.hb-prev-tab-base { height: 1.5px; }
.hb-prev-tab-svg { position: absolute; left: 0; top: 0; display: block; overflow: visible; }
.hb-prev-tabs.ind-fill { gap: .4rem; }
.hb-prev-tabs.ind-fill .hb-prev-tab { padding: .25rem .5rem; }
.hb-prev-tabs.tabs-text.ind-fill .hb-prev-tab { padding: .25rem .6rem; }
/* Raised tab: room either side for the sweep, and its open bottom meets the
   baseline, so no strip padding below. */
.hb-prev-tabs.ind-outline { gap: 1rem; padding: 0 8px; }
.hb-prev-tabs.ind-outline .hb-prev-tab { padding: .3rem .6rem .4rem; }

/* Product switch when the active tab changes. */
.hb-tab-fade-enter-active, .hb-tab-fade-leave-active { transition: opacity .18s ease; }
.hb-tab-fade-enter-from, .hb-tab-fade-leave-to { opacity: 0; }
.hb-tab-slide-enter-active, .hb-tab-slide-leave-active { transition: opacity .18s ease, transform .18s ease; }
.hb-tab-slide-enter-from { opacity: 0; transform: translateX(24px); }
.hb-tab-slide-leave-to { opacity: 0; transform: translateX(-24px); }

.hb-prev-products.lay-horizontal {
    display: flex;
    flex-wrap: nowrap;
    overflow-x: auto;
}

.hb-prev-products.lay-horizontal .hb-prev-product {
    flex: 0 0 auto;
    width: 96px;
}

.hb-prev-products.lay-list .hb-prev-product {
    display: flex;
    align-items: center;
    gap: .5rem;
    margin-bottom: .35rem;
}

.hb-prev-products.lay-list .hb-prev-product-img {
    width: 56px;
    flex: none;
}

/* Two per row on web: the grid gap already spaces the rows. */
.hb-prev-products.lay-list-web .hb-prev-product {
    margin-bottom: 0;
}

.hb-prev-product {
    background: #fff;
    border: 1px solid #f1f3f5;
    overflow: hidden;
}

.hb-prev-product-img {
    aspect-ratio: 1 / 1;
    background: #f1f3f5;
}

.hb-prev-product-img img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.hb-prev-product-name {
    font-size: .65rem;
    padding: 3px 4px 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.hb-prev-product-price {
    font-size: .62rem;
    padding: 0 4px 4px;
    display: flex;
    gap: 4px;
    align-items: baseline;
}

.hb-pp-final {
    font-weight: 700;
    color: #111;
}

.hb-pp-mrp {
    color: #999;
    text-decoration: line-through;
    font-size: .55rem;
}

.hb-prev-brands {
    padding: .35rem 0;
}

.hb-prev-brands-list {
    display: flex;
    flex-wrap: wrap;
    padding: .25rem 0;
}

.hb-prev-brands-list.cat-horizontal,
.hb-prev-brands-list.cat-circular {
    flex-wrap: nowrap;
    overflow-x: auto;
}

.hb-prev-brand {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 3px;
    flex: none;
    text-align: center;
}

.hb-prev-brand-img {
    width: 56px;
    height: 56px;
    background: #f7f7f7;
    border: 1px solid #eee;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    color: #555;
    font-weight: 700;
}

.hb-prev-brand-img.circle {
    border-radius: 50%;
}

.hb-prev-brand-img img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    padding: 4px;
}

.hb-prev-brand small {
    font-size: .6rem;
    line-height: 1.1;
    color: #444;
}

.hb-prev-text {
    border-radius: 4px;
    padding: 10px !important;
}

.hb-prev-text-heading {
    font-size: 1rem;
    font-weight: 800;
    color: inherit;
}

.hb-prev-text-sub {
    font-size: .72rem;
    margin-top: 2px;
    opacity: .85;
    color: inherit;
    white-space: pre-line;
}

.hb-approx {
    position: absolute;
    top: 2px;
    right: 4px;
    font-size: .55rem;
    background: rgba(0, 0, 0, .55);
    color: #fff;
    padding: 1px 5px;
    border-radius: 3px;
}

/* Hide scrollbars everywhere (keep scroll behavior). Horizontal rails are
   scrolled by click-and-drag via the v-drag-scroll directive. */
.hb-device-screen,
.hb-cat-rail,
.hb-prev-cats,
.hb-prev-products,
.hb-prev-brands-list,
.hb-prev-banner-viewport {
    scrollbar-width: none;
    -ms-overflow-style: none;
}
.hb-device-screen::-webkit-scrollbar,
.hb-cat-rail::-webkit-scrollbar,
.hb-prev-cats::-webkit-scrollbar,
.hb-prev-products::-webkit-scrollbar,
.hb-prev-brands-list::-webkit-scrollbar,
.hb-prev-banner-viewport::-webkit-scrollbar {
    display: none;
}
</style>
<style scoped>
/* Click-to-edit affordance over each previewed section. */
.hb-prev-section { position: relative; cursor: pointer; }
.hb-prev-section.is-inactive { opacity: .45; }
.hb-prev-section.is-selected { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; border-radius: 4px; }
.hb-prev-edit {
    position: absolute; top: 4px; right: 4px; z-index: 6;
    width: 24px; height: 24px; padding: 0; border: none; border-radius: 6px;
    background: var(--theme-primary-500); color: #fff;
    display: none; align-items: center; justify-content: center;
    box-shadow: 0 1px 4px rgba(0,0,0,.25);
}
.hb-prev-section:hover .hb-prev-edit { display: inline-flex; }

.hb-prev-sec-sub { font-size: 10px; opacity: .75; margin: -4px 0 6px; padding: 0 10px; }
.hb-prev-sellers { display: flex; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; }
.hb-prev-sellers::-webkit-scrollbar { display: none; }
.hb-prev-sellers.cat-grid { overflow: visible; }
.hb-prev-seller { display: flex; align-items: center; gap: 6px; min-width: 120px; padding: 6px; border: 1px solid #ececec; border-radius: 8px; background: #fff; }
.hb-prev-sellers.cat-grid .hb-prev-seller { min-width: 0; }
.hb-prev-seller-logo { width: 30px; height: 30px; flex: none; border-radius: 6px; background: #f3f4f6; display: flex; align-items: center; justify-content: center; overflow: hidden; color: #9ca3af; }
.hb-prev-seller-logo img { width: 100%; height: 100%; object-fit: cover; }
.hb-prev-seller-meta { min-width: 0; line-height: 1.15; }
.hb-prev-seller-meta small { font-size: 9px; color: #111; }
.hb-prev-seller-dist { color: #6b7280 !important; font-size: 8px !important; }
</style>
