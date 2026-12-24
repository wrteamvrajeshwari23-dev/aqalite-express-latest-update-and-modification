<template>
    <div class="pk fullscreen-pos" :class="['pk-layout-' + posLayout, { 'pk-list': viewMode === 'list' }]">
        <div class="pk-body">
        <!-- ===================== Header: menu, scan / search, customer, register, tools ===================== -->
        <div class="pk-top" role="banner">
            <button type="button" class="pk-btn pk-icon" @click="posToggleSidebar" :aria-label="__('menu', 'Menu')"
                v-b-tooltip.hover.bottom :title="__('pos_sidebar_cycle', 'Menu: show / minimize / hide')">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>

            <form class="pk-scan" role="search" @submit.prevent="submitScanBox">
                <i class="bi bi-upc-scan pk-scan-icon" aria-hidden="true"></i>
                <input type="text" class="pk-scan-input" v-model="searchTerm" @input="debounceSearch" autocomplete="off"
                    :placeholder="__('pos_scan_placeholder', 'Scan or type a barcode / product name')" :aria-label="__('pos_scan_placeholder', 'Scan or type a barcode / product name')">
                <span v-if="pendingQty > 1 || qtyDigits" class="pos-chip is-qty" role="status">
                    × {{ qtyDigits || pendingQty }}<span v-if="qtyDigits" class="pos-chip-hint">*</span>
                </span>
                <span v-if="scanBusy || lastScan" class="pos-chip pk-scan-state" :class="{ 'is-busy': scanBusy, 'is-ok': lastScan && lastScan.ok && !scanBusy, 'is-err': lastScan && !lastScan.ok && !scanBusy }"
                    role="status" aria-live="polite">
                    <span v-if="scanBusy">{{ __('pos_scanning', 'Looking up…') }}</span>
                    <span v-else class="pos-chip-text">{{ lastScan.ok ? (lastScan.name || lastScan.code) : lastScan.code }}</span>
                </span>
                <kbd class="pos-kbd">F2</kbd>
                <button type="submit" class="pk-scan-add">{{ __('add', 'Add') }}</button>
            </form>

            <!-- Customer: walk-in by default; search, cash sale or register a new one -->
            <div class="pk-customer" ref="customerMenu">
                <button type="button" class="pk-btn" @click="toggleCustomerMenu" :aria-expanded="showCustomerMenu">
                    <i class="bi bi-person" aria-hidden="true"></i>
                    <span class="pk-ellipsis">{{ selectedUser ? selectedUser.name : __('walk_in_customer', 'Walk-in customer') }}</span>
                    <kbd class="pos-kbd">F3</kbd>
                    <i class="bi bi-chevron-down pk-caret" aria-hidden="true"></i>
                </button>
                <div v-if="showCustomerMenu" class="pk-menu pk-customer-menu">
                    <input type="text" class="form-control" v-model="customerSearchTerm" @input="searchCustomers"
                        :placeholder="__('search_customer')" :aria-label="__('search_customer')" aria-describedby="pkCustHint">
                    <!-- SellerPosController: 1-2 characters search this store's till (POS) customers; 3+ also registered ones -->
                    <div id="pkCustHint" class="pk-cust-hint">
                        {{ __('pos_customer_search_hint', 'Name or mobile. Type 3+ characters to also search registered customers.') }}
                    </div>
                    <div class="pk-menu-list" aria-live="polite">
                        <button type="button" class="pk-menu-item" @click="selectCashSale(); showCustomerMenu = false">
                            <i class="bi bi-cash" aria-hidden="true"></i>{{ __('walk_in_customer', 'Walk-in customer') }}
                        </button>
                        <button v-for="user in filteredUsers" :key="user.id + '-' + user.user_type" type="button" class="pk-menu-item"
                            @click="selectUser(user); showCustomerMenu = false">
                            <i class="bi bi-person" aria-hidden="true"></i>
                            <span class="pk-cust-main">
                                <span class="pk-cust-name">{{ user.name }}</span>
                                <span v-if="user.mobile" class="pk-cust-phone">{{ user.mobile }}</span>
                            </span>
                            <span class="pk-cust-tag" :class="user.user_type === 'pos' ? 'is-pos' : 'is-reg'">
                                {{ user.user_type === 'pos' ? __('pos_tag', 'POS') : __('registered', 'Registered') }}
                            </span>
                        </button>
                        <!-- Searched and nothing found: register the typed name / mobile as a new customer -->
                        <button v-if="canSell && customerNoMatch" type="button" class="pk-menu-item pk-cust-new"
                            @click="registerFromSearch">
                            <i class="bi bi-person-plus" aria-hidden="true"></i>
                            <span class="pk-cust-main">
                                <span class="pk-cust-name">{{ __('pos_no_match_register', 'No match – register new customer') }}</span>
                                <span class="pk-cust-phone">“{{ customerSearchTerm.trim() }}”</span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>
            <button v-if="canSell" type="button" class="pk-btn pk-accent" @click="customerPrefill = ''; showCustomerDialog = true">
                <i class="bi bi-person-plus" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('pos_new_customer_short', 'New') }}</span>
            </button>
            <template v-if="registerEnabled && register && canUseRegister">
                <button type="button" class="pk-btn" @click="startCashMove('in')">
                    <i class="bi bi-arrow-down-up" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('pos_cash_in_out', 'Cash in/out') }}</span>
                </button>
                <button type="button" class="pk-btn" @click="startCloseRegister">
                    <i class="bi bi-lock" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('pos_close_register', 'Close register') }}</span>
                </button>
            </template>

            <div class="pk-top-end">
                <button type="button" class="pk-btn pk-icon" @click="toggleFullscreen"
                    v-b-tooltip.hover.bottom :title="__('fullscreen', 'Full screen')" :aria-label="__('fullscreen', 'Full screen')">
                    <i :class="isBrowserFullscreen ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen'" aria-hidden="true"></i>
                </button>
                <!-- Scan / add sound: mute, normal, loud -->
                <div class="pk-drop" ref="soundMenu">
                    <button type="button" class="pk-btn pk-icon" :class="{ 'is-off': soundLevel === 'mute' }" @click="showSoundMenu = !showSoundMenu"
                        :aria-expanded="showSoundMenu" :aria-label="__('pos_sound', 'Sound')" v-b-tooltip.hover.bottom :title="__('pos_sound', 'Sound')">
                        <i :class="soundIcon" aria-hidden="true"></i>
                    </button>
                    <div v-if="showSoundMenu" class="pk-menu pk-menu-end pk-sound-menu">
                        <button v-for="o in soundOptions" :key="o.value" type="button" class="pk-menu-item" :class="{ active: soundLevel === o.value }"
                            @click="setSoundLevel(o.value)">
                            <i :class="o.icon" aria-hidden="true"></i>{{ o.label }}
                            <i v-if="soundLevel === o.value" class="bi bi-check2 ms-auto" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <button type="button" class="pk-btn pk-icon" @click="toggleTheme"
                    v-b-tooltip.hover.bottom :title="isDarkTheme ? __('light_mode', 'Light mode') : __('dark_mode', 'Dark mode')"
                    :aria-label="isDarkTheme ? __('light_mode', 'Light mode') : __('dark_mode', 'Dark mode')">
                    <i :class="isDarkTheme ? 'bi bi-sun' : 'bi bi-moon'" aria-hidden="true"></i>
                </button>
                <!-- Language: same list and switch as the panel header -->
                <div class="pk-drop" ref="langMenu">
                    <button type="button" class="pk-btn" @click="toggleLangMenu" :aria-expanded="showLangMenu" :aria-label="__('language', 'Language')">
                        <i class="bi bi-globe2" aria-hidden="true"></i><span>{{ currentLangCode.toUpperCase() }}</span>
                    </button>
                    <div v-if="showLangMenu" class="pk-menu pk-menu-end">
                        <div class="pk-menu-list mt-0">
                            <button v-for="l in posLanguages" :key="l.code" type="button" class="pk-menu-item" :class="{ active: l.code === currentLangCode }"
                                @click="switchLanguage(l.code)">
                                <span class="pk-lang-code">{{ String(l.code).toUpperCase() }}</span>{{ l.name }}
                                <i v-if="l.code === currentLangCode" class="bi bi-check2 ms-auto" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <!-- Signed-in user: exit POS, scan sound -->
                <div class="pk-drop" ref="userMenu">
                    <button type="button" class="pk-btn pk-user" @click="showUserMenu = !showUserMenu" :aria-expanded="showUserMenu">
                        <span class="pk-avatar" aria-hidden="true">{{ userInitial }}</span>
                        <span class="pk-ellipsis pk-hide-sm">{{ userName }}</span>
                    </button>
                    <div v-if="showUserMenu" class="pk-menu pk-menu-end pk-user-menu">
                        <div class="pk-user-head">
                            <strong class="pk-ellipsis">{{ userName }}</strong>
                            <small class="pk-ellipsis">{{ storeName }}</small>
                        </div>
                        <button type="button" class="pk-menu-item" @click="showUserMenu = false; showShortcuts = true">
                            <i class="bi bi-keyboard" aria-hidden="true"></i>{{ __('pos_shortcuts', 'Keyboard shortcuts') }}<kbd class="pos-kbd ms-auto">F1</kbd>
                        </button>
                        <button type="button" class="pk-menu-item" @click="showUserMenu = false; confirmExit()">
                            <i class="bi bi-door-open" aria-hidden="true"></i>{{ __('exit_pos') }}
                        </button>
                        <div class="pk-menu-sep" role="separator"></div>
                        <button type="button" class="pk-menu-item pk-danger" @click="showUserMenu = false; posLogout()">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>{{ __('logout') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="pk-main">
            <!-- ===================== Products ===================== -->
            <section class="pk-products" :aria-label="__('products')">
                <div class="pk-chips" role="tablist" :aria-label="__('categories', 'Categories')">
                    <button type="button" class="pk-chip" :class="{ active: !selectedCategory }" role="tab" :aria-selected="!selectedCategory"
                        @click="selectCategory('')">
                        {{ __('all', 'All') }}
                    </button>
                    <button v-for="c in categoryChips" :key="c.id" type="button" class="pk-chip" role="tab"
                        :class="{ active: String(selectedCategory) === String(c.id) }" :aria-selected="String(selectedCategory) === String(c.id)"
                        @click="selectCategory(c.id)">
                        {{ c.name }}<span v-if="c.product_count !== undefined" class="pk-chip-count">{{ c.product_count }}</span>
                    </button>
                </div>

                <div class="pk-filters">
                    <div class="pk-seg" role="group" :aria-label="__('stock', 'Stock')">
                        <button v-for="o in stockFilterOptions" :key="o.value" type="button" :class="{ active: stockFilter === o.value }"
                            :aria-pressed="stockFilter === o.value" @click="setStockFilter(o.value)">{{ o.label }}</button>
                    </div>
                    <div class="pk-filters-end">
                        <select class="form-select form-select-sm pk-sort" v-model="sortBy" @change="getProducts()" :aria-label="__('sort_by', 'Sort by')">
                            <option v-for="o in sortOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <div class="pk-seg pk-seg-icons" role="group" :aria-label="__('view', 'View')">
                            <button type="button" :class="{ active: viewMode === 'grid' }" @click="setViewMode('grid')" :aria-label="__('grid_view', 'Grid view')" :aria-pressed="viewMode === 'grid'">
                                <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
                            </button>
                            <button type="button" :class="{ active: viewMode === 'list' }" @click="setViewMode('list')" :aria-label="__('list_view', 'List view')" :aria-pressed="viewMode === 'list'">
                                <i class="bi bi-list-ul" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="pk-grid-wrap">
                    <!-- Loading: placeholders shaped like the product cards (grid) or rows (list) -->
                    <div v-if="loading" class="pk-grid" aria-busy="true" :aria-label="__('loading', 'Loading')">
                        <div v-for="n in 12" :key="'sk' + n" class="pk-card pk-skel-card" aria-hidden="true">
                            <div class="pk-card-img"><span class="pk-skel pk-skel-img"></span></div>
                            <div class="pk-card-body">
                                <span class="pk-skel pk-skel-line" style="width: 78%"></span>
                                <span class="pk-skel pk-skel-line pk-skel-sm" style="width: 52%"></span>
                                <span class="pk-skel pk-skel-line pk-skel-sm" style="width: 40%"></span>
                                <div class="pk-card-foot">
                                    <span class="pk-skel pk-skel-price"></span>
                                    <span class="pk-skel pk-skel-btn"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else-if="products.length === 0" class="pk-empty">
                        <i class="bi bi-box-seam" aria-hidden="true"></i>
                        <p class="mb-0">{{ __('no_products_found') }}</p>
                    </div>
                    <div v-else class="pk-grid">
                        <!-- A tap anywhere on the card adds it; keyboard and screen readers use the card's own button
                             (pk-card-hit, covers the card, mouse passes through it), the other buttons stay separate. -->
                        <div v-for="{ product, s } in productCards" :key="product.id" class="pk-card" :data-pid="product.id"
                            :class="{ 'is-out': s.out, 'in-cart': s.inCart > 0 }" @click="posTapAdd(product)">
                            <button type="button" class="pk-card-hit" :aria-label="product.name" :aria-disabled="s.out ? 'true' : null"
                                @click.stop="posTapAdd(product)"></button>
                            <div class="pk-card-img">
                                <img :src="product.image_url || $placeholderImage" :alt="product.name" loading="lazy">
                                <span v-if="s.off > 0" class="pk-badge pk-badge-off">-{{ s.off }}%</span>
                                <span v-else-if="product.is_new" class="pk-badge pk-badge-new">{{ __('new', 'New') }}</span>
                                <span v-if="s.inCart > 0" class="pk-badge pk-badge-cart">{{ s.inCart }} {{ __('in_cart', 'in cart') }}</span>
                                <button type="button" class="pk-info" @click.stop="viewProductDetails(product)"
                                    v-b-tooltip.hover :title="__('details', 'Details')" :aria-label="__('details', 'Details') + ': ' + product.name">
                                    <i class="bi bi-info" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="pk-card-body">
                                <div class="pk-card-name" :title="product.name">{{ product.name }}</div>
                                <div class="pk-card-sub">
                                    <span v-if="product.barcode" class="pk-mono">{{ product.barcode }}</span>
                                    <span v-else-if="s.variant">{{ variantLabel(s.variant) }}</span>
                                </div>
                                <div class="pk-stock" :class="'is-' + s.level">
                                    <span class="pk-dot" aria-hidden="true"></span>{{ s.stockText }}
                                </div>
                                <div class="pk-card-foot">
                                    <div class="pk-price">
                                        <small v-if="s.off > 0" class="pk-was">{{ $currency }}{{ $money(s.variant.price) }}</small>
                                        <strong>{{ $currency }}{{ $money(s.unitPrice) }}</strong>
                                    </div>
                                    <button v-if="(product.variants || []).length > 1" type="button" class="pk-options" @click.stop="viewProductDetails(product)"
                                        :aria-label="product.variants.length + ' ' + __('options', 'options') + ': ' + product.name">
                                        {{ product.variants.length }} {{ __('options', 'options') }} <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                    </button>
                                    <div v-else-if="s.line > -1 && cart[s.line]" class="pk-step" @click.stop>
                                        <button type="button" @click="decreaseQuantity(s.line)" :aria-label="__('decrease', 'Decrease') + ': ' + product.name">−</button>
                                        <span>{{ cart[s.line].quantity }}</span>
                                        <button type="button" @click="increaseQuantity(s.line, cart[s.line])" :aria-label="__('increase', 'Increase') + ': ' + product.name">+</button>
                                    </div>
                                    <span v-else-if="!s.out" class="pk-plus" aria-hidden="true"><i class="bi bi-plus"></i></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pk-pager">
                    <table-count :current-page="currentPage" :per-page="perPage" :total-rows="paginationInfo.total"></table-count>
                    <app-pagination v-model="currentPage" :total-rows="paginationInfo.total" :per-page="perPage" align="end"
                        class="figma-pagination mb-0" no-goto-end-buttons no-ellipsis @update:model-value="getProducts"></app-pagination>
                </div>
            </section>

            <!-- ===================== Cart ===================== -->
            <aside class="pk-cart" :aria-label="__('cart')">
                <div class="pk-cart-head">
                    <h2>{{ __('cart') }}</h2>
                    <span class="pk-count">{{ cart.length }}</span>
                    <span class="pk-bill">{{ viewingPreviousOrder ? __('previous_bill') : __('bill') + ' ' + (activeTabIndex + 1) }}</span>
                    <button type="button" class="pk-link pk-muted ms-auto" @click="showShortcuts = true"
                        v-b-tooltip.hover :title="__('pos_shortcuts', 'Keyboard shortcuts') + ' (F1)'" :aria-label="__('pos_shortcuts', 'Keyboard shortcuts')">
                        <i class="bi bi-keyboard" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="pk-link pk-muted" @click="clearCart" :disabled="!cart.length">
                        <i class="bi bi-trash" aria-hidden="true"></i>{{ __('clear_all', 'Clear all') }}
                    </button>
                </div>

                <div class="pk-lines">
                    <div v-if="cart.length === 0" class="pk-empty">
                        <i class="bi bi-cart3" aria-hidden="true"></i>
                        <p class="mb-0">{{ __('cart_empty') }}</p>
                        <small>{{ __('pos_scan_note_short', 'Scan a barcode or tap a product') }}</small>
                    </div>
                    <div v-for="(item, index) in cart" :key="item.uid || index" class="pk-line"
                        :class="{ 'is-selected': selectedLine === index, 'is-flash': flashLine === index }" @click="selectedLine = index">
                        <img class="pk-line-img" :src="item.image || $placeholderImage" :alt="item.name">
                        <div class="pk-line-info">
                            <div class="pk-line-name" :title="item.name">{{ item.name }}</div>
                            <div class="pk-line-sub">
                                <span>{{ item.variant ? variantLabel(item.variant) : item.variant_name }}</span>
                                · {{ $currency }}{{ $money(item.price) }}
                            </div>
                            <div v-if="item.selected_addons && item.selected_addons.length" class="pk-line-addons">+ {{ item.selected_addons.map(a => a.name).join(', ') }}</div>
                        </div>
                        <div class="pk-step" @click.stop>
                            <button type="button" @click="decreaseQuantity(index)" :aria-label="__('decrease', 'Decrease')">−</button>
                            <input type="number" min="1" step="1" inputmode="numeric" v-model.number="item.quantity" @change="updateCartItem(index)" :aria-label="__('quantity') + ': ' + item.name">
                            <button type="button" @click="increaseQuantity(index, item)" :aria-label="__('increase', 'Increase')">+</button>
                        </div>
                        <div class="pk-line-total">{{ $currency }}{{ $money(item.price * item.quantity) }}</div>
                        <button type="button" class="pk-x" @click.stop="removeFromCart(index)" :aria-label="__('remove', 'Remove') + ': ' + item.name">
                            <i class="bi bi-x" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <!-- Cart footer: total payable + Place order (payment details open in a dialog) -->
                <div class="pk-totals pk-totals-compact">
                    <div class="pk-row pk-grand"><span>{{ __('pos_total_payable', 'Total payable') }}</span><strong>{{ $currency }}{{ $money(totals.total) }}</strong></div>
                    <button v-if="canSubmitBill" type="button" class="pk-paynow" @click="openPayment" :disabled="cart.length === 0">
                        <i class="bi bi-bag-check" aria-hidden="true"></i>
                        {{ viewingPreviousOrder ? __('update_order', 'Update order') : __('place_order', 'Place order') }}
                        <kbd class="pos-kbd">F9</kbd>
                    </button>
                </div>
            </aside>
        </div>

        <!-- ===================== Bottom bar ===================== -->
        <footer class="pk-bottom">
            <div class="pk-bills">
                <div v-for="(tab, index) in tabs" :key="tab.id" class="pk-bill-tab" :class="{ active: activeTabIndex === index && !viewingPreviousOrder }">
                    <button type="button" class="pk-bill-open" @click="switchTab(index)" :aria-pressed="activeTabIndex === index && !viewingPreviousOrder">
                        {{ __('bill') }} {{ index + 1 }}
                        <span v-if="tab.cart && tab.cart.length" class="pk-chip-count">{{ tab.cart.length }}</span>
                    </button>
                    <button v-if="tabs.length > 1" type="button" class="pk-bill-close" :aria-label="__('close') + ': ' + __('bill') + ' ' + (index + 1)" @click="closeTab(index)">×</button>
                </div>
                <button type="button" class="pk-btn" @click="tabs.length < 5 ? addNewTab() : null" :disabled="tabs.length >= 5">
                    <i class="bi bi-pause-circle" aria-hidden="true"></i>{{ __('hold', 'Hold') }}<kbd class="pos-kbd">F8</kbd>
                </button>
            </div>
            <div class="pk-actions">
                <button type="button" class="pk-btn" @click="showDiscountModal" :disabled="cart.length === 0">
                    <i class="bi bi-percent" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('discount') }}</span><kbd class="pos-kbd">F4</kbd>
                </button>
                <button type="button" class="pk-btn" @click="showAdditionalChargeModal" :disabled="cart.length === 0">
                    <i class="bi bi-plus-circle" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('charges', 'Charges') }}</span><kbd class="pos-kbd">F7</kbd>
                </button>
                <button v-if="canSell" type="button" class="pk-btn" @click="openReturn">
                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('return', 'Return') }}</span><kbd class="pos-kbd">Alt+R</kbd>
                </button>
                <button type="button" class="pk-btn" :class="{ active: viewingPreviousOrder }" @click="togglePreviousBill">
                    <i class="bi bi-receipt" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('pos_previous_bills', 'Previous bills') }}</span>
                </button>
                <button type="button" class="pk-btn pk-danger" @click="clearCart" :disabled="cart.length === 0">
                    <i class="bi bi-x-circle" aria-hidden="true"></i><span class="pk-hide-sm">{{ __('cancel_sale', 'Cancel sale') }}</span>
                </button>
            </div>
            <div class="pk-status">
                <span class="pk-online" :class="{ off: !isOnline }"><span class="pk-dot" aria-hidden="true"></span>{{ isOnline ? __('online', 'Online') : __('offline', 'Offline') }}</span>
                <span v-if="registerEnabled && register" class="pk-opened">{{ __('pos_opened', 'Opened') }} {{ registerOpenedAt }}</span>
                <div class="pk-seg pk-seg-icons" role="group" :aria-label="__('pos_layout', 'Layout')">
                    <button v-for="l in layoutOptions" :key="l.value" type="button" :class="{ active: posLayout === l.value }"
                        @click="setPosLayout(l.value)" :aria-pressed="posLayout === l.value" :aria-label="l.label" v-b-tooltip.hover.top :title="l.label">
                        <i :class="l.icon" aria-hidden="true"></i>
                    </button>
                </div>
                <button type="button" class="pk-btn" :class="{ active: showCalc }" @click="showCalc = !showCalc" :aria-label="__('calculator', 'Calculator')"
                    v-b-tooltip.hover.top :title="__('calculator', 'Calculator')">
                    <i class="bi bi-calculator" aria-hidden="true"></i><kbd class="pos-kbd">F6</kbd>
                </button>
                <button type="button" class="pk-btn pk-icon pk-key" @click="showShortcuts = !showShortcuts" :aria-label="__('pos_shortcuts', 'Keyboard shortcuts')"
                    v-b-tooltip.hover.top :title="__('pos_shortcuts', 'Keyboard shortcuts') + ' (F1)'">
                    <i class="bi bi-keyboard" aria-hidden="true"></i>
                </button>
            </div>
        </footer>

        <!-- Phones: total and Place order stay in reach while the product list is scrolled (shown by CSS up to 767px) -->
        <div class="pk-mbar">
            <button type="button" class="pk-mbar-cart" @click="scrollToCart" :aria-label="__('cart') + ': ' + cart.length">
                <span class="pk-count">{{ cart.length }}</span>
                <span class="pk-mbar-total">{{ $currency }}{{ $money(totals.total) }}</span>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
            <button v-if="canSubmitBill" type="button" class="pk-paynow" @click="openPayment" :disabled="cart.length === 0">
                <i class="bi bi-bag-check" aria-hidden="true"></i>
                {{ viewingPreviousOrder ? __('update_order', 'Update order') : __('place_order', 'Place order') }}
            </button>
        </div>
        </div>

        <!-- Payment: bill breakdown, payment method, cash received / change; Pay now or Save & print -->
        <pos-dialog v-if="showPayment" :title="viewingPreviousOrder ? __('update_order', 'Update order') : __('pos_payment', 'Payment')" icon="bi bi-wallet2" width="460px" @close="closePayment">
            <form id="posPaymentForm" class="pk-totals pk-pay-dialog" @submit.prevent="confirmPayment(false)">
                <!-- The server worked out another total (prices changed): its prices are now in the bill -->
                <div v-if="payNotice" class="pk-pay-notice" role="alert">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    <div>
                        <strong>{{ payNotice.message }}</strong>
                        <span>{{ __('pos_new_total', 'New total') }}: {{ $currency }}{{ $money(payNotice.total) }}. {{ __('pos_check_and_pay_again', 'Check the bill and pay again.') }}</span>
                    </div>
                </div>
                <div class="pk-row"><span>{{ __('subtotal') }}</span><span>{{ $currency }}{{ $money(totals.subtotal) }}</span></div>
                <div v-if="discount.amount > 0 || discount.percentage > 0" class="pk-row pk-minus">
                    <span>{{ __('discount') }}<template v-if="discount.percentage > 0"> ({{ discount.percentage }}%)</template></span>
                    <span>-{{ $currency }}{{ $money(totals.discount) }}</span>
                </div>
                <div v-if="totals.taxAdded > 0" class="pk-row">
                    <span>{{ __('tax', 'Tax') }}</span><span>{{ $currency }}{{ $money(totals.taxAdded) }}</span>
                </div>
                <div v-if="totals.taxIncluded > 0" class="pk-row pk-row-note">
                    <span>{{ __('pos_tax_included', 'Tax included in prices') }}</span><span>{{ $currency }}{{ $money(totals.taxIncluded) }}</span>
                </div>
                <div v-for="(charge, index) in additionalCharges" :key="'c' + index" class="pk-row">
                    <span>{{ charge.charge_name }}</span><span>{{ $currency }}{{ $money(charge.amount) }}</span>
                </div>
                <div class="pk-row pk-grand"><span>{{ __('pos_total_payable', 'Total payable') }}</span><strong>{{ $currency }}{{ $money(totals.total) }}</strong></div>

                <div class="pk-pay-methods" role="radiogroup" :aria-label="__('select_payment_method')">
                    <button v-for="m in paymentOptions" :key="m.id" type="button" role="radio" :aria-checked="paymentMethod === m.id"
                        :class="{ active: paymentMethod === m.id }" @click="paymentMethod = m.id">
                        <i :class="m.icon" aria-hidden="true"></i>{{ m.name }}
                    </button>
                </div>

                <!-- Company invoice (optional): company name and tax ID printed on this bill -->
                <div v-if="cart.length && companyInvoiceEnabled" class="pk-company">
                    <div class="form-check form-switch mb-0">
                        <input id="posCompanyOn" class="form-check-input" type="checkbox" role="switch" v-model="business.on">
                        <label for="posCompanyOn" class="form-check-label">{{ __('company_invoice', 'Company invoice') }}</label>
                    </div>
                    <div v-if="business.on" class="pk-company-fields">
                        <input type="text" class="form-control form-control-sm" maxlength="191" autocomplete="off"
                            v-model="business.name" :placeholder="__('company_name', 'Company name')" :aria-label="__('company_name', 'Company name')">
                        <input type="text" class="form-control form-control-sm" maxlength="30" autocomplete="off"
                            v-model="business.taxId" :placeholder="__('tax_id', 'Tax ID')" :aria-label="__('tax_id', 'Tax ID')">
                    </div>
                </div>

                <!-- Cash: amount received and change to give back (shown to the cashier only) -->
                <div v-if="paymentMethod === 'cash' && cart.length" class="pos-cash">
                    <div class="pk-cash-top">
                        <label for="posCashReceived" class="mb-0">{{ __('pos_amount_received', 'Amount received') }}</label>
                        <div class="input-group input-group-sm pk-cash-input">
                            <span class="input-group-text">{{ $currency }}</span>
                            <input id="posCashReceived" type="number" min="0" step="any" inputmode="decimal" class="form-control"
                                :value="cashReceived" @input="cashReceived = $event.target.value" :placeholder="$money(totals.total)">
                        </div>
                    </div>
                    <div class="pos-cash-quick">
                        <button v-for="amount in quickCashAmounts" :key="amount" type="button" class="btn btn-sm pos-cash-btn" @click="cashReceived = String(amount)">
                            {{ amount === roundedTotal ? __('pos_exact', 'Exact') : $currency + $money(amount) }}
                        </button>
                    </div>
                    <div v-if="cashReceived !== ''" class="pos-cash-change" :class="changeDue >= 0 ? 'is-ok' : 'is-short'">
                        <span>{{ changeDue >= 0 ? __('pos_change_due', 'Change to return') : __('pos_amount_short', 'Still to pay') }}</span>
                        <strong>{{ $currency }}{{ $money(Math.abs(changeDue)) }}</strong>
                    </div>
                </div>

            </form>
            <template #footer>
                <button type="button" class="pd-btn" @click="confirmPayment(true)" :disabled="cart.length === 0 || paying">
                    <i class="bi bi-printer me-1" aria-hidden="true"></i>{{ __('save_and_print_bill') }}<kbd class="pos-kbd">F10</kbd>
                </button>
                <button type="submit" form="posPaymentForm" class="pd-btn pd-primary" :disabled="cart.length === 0 || paying">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>{{ __('pay_now', 'Pay now') }} {{ $currency }}{{ $money(totals.total) }}
                </button>
            </template>
        </pos-dialog>

        <!-- Calculator (F6) -->
        <pos-calculator v-if="showCalc" :total="totals.total" @close="showCalc = false"
            @use="v => { cashReceived = String(v); paymentMethod = 'cash'; showCalc = false; }"></pos-calculator>

        <!-- Open register: asked before the first sale whenever the register is in use and none is open -->
        <pos-dialog v-if="needsRegister" :title="__('pos_open_register', 'Open register')" icon="bi bi-unlock" width="440px" locked>
            <template v-if="canUseRegister">
                <p class="pd-hint mb-3">{{ __('pos_open_register_sub', 'Start a new shift to begin taking sales.') }}</p>
                <form id="posOpenRegisterForm" novalidate @submit.prevent="openRegister">
                    <div class="pd-field">
                        <label class="pd-label" for="posOpeningCash">{{ __('pos_starting_cash', 'Starting cash amount') }} <span class="req">*</span></label>
                        <div class="input-group input-group-lg">
                            <span class="input-group-text">{{ $currency }}</span>
                            <input id="posOpeningCash" type="number" min="0" step="any" inputmode="decimal" class="form-control pk-cash-big"
                                :class="{ 'is-invalid': regErrors.opening }" @input="regErrors.opening = ''"
                                v-model="registerForm.opening_cash" placeholder="0.00" required>
                        </div>
                        <div v-if="regErrors.opening" class="pd-error">{{ regErrors.opening }}</div>
                        <div class="pd-hint mt-1">{{ __('pos_opening_info', "This amount is the opening balance of today's sales session.") }}</div>
                    </div>
                    <div class="pd-field mb-0">
                        <label class="pd-label" for="posOpeningNote">{{ __('note', 'Note') }}</label>
                        <input id="posOpeningNote" type="text" class="form-control" v-model="registerForm.note" maxlength="190" :placeholder="__('optional', 'Optional')">
                    </div>
                </form>
            </template>
            <div v-else class="pk-open-info mb-0"><i class="bi bi-lock" aria-hidden="true"></i>{{ __('pos_register_ask_owner', 'No cash register is open. Ask the store owner (or a user allowed to open registers) to open one before you start selling.') }}</div>
            <template #footer>
                <button type="button" class="pd-btn" @click="exitPos"><i class="bi bi-box-arrow-left me-1" aria-hidden="true"></i>{{ __('exit_pos') }}</button>
                <button v-if="canUseRegister" type="submit" form="posOpenRegisterForm" class="pd-btn pd-primary" :disabled="registerBusy">
                    <i class="bi bi-play me-1" aria-hidden="true"></i>{{ __('pos_open_register', 'Open register') }}</button>
                <button v-else type="button" class="pd-btn pd-primary" @click="loadRegister">{{ __('refresh', 'Refresh') }}</button>
            </template>
        </pos-dialog>

        <!-- Cash in / out -->
        <pos-dialog v-if="cashMove" :title="__('pos_cash_in_out', 'Cash in/out')" icon="bi bi-arrow-down-up" width="440px" @close="cashMove = null">
            <div class="pd-field">
                <div class="pd-seg" style="grid-template-columns: 1fr 1fr" role="radiogroup">
                    <button type="button" role="radio" :aria-checked="cashMove.type === 'in'" :class="{ active: cashMove.type === 'in' }" @click="cashMove.type = 'in'">
                        <i class="bi bi-box-arrow-in-down me-1" aria-hidden="true"></i>{{ __('pos_cash_in', 'Cash in') }}</button>
                    <button type="button" role="radio" :aria-checked="cashMove.type === 'out'" :class="{ active: cashMove.type === 'out' }" @click="cashMove.type = 'out'">
                        <i class="bi bi-box-arrow-up me-1" aria-hidden="true"></i>{{ __('pos_cash_out', 'Cash out') }}</button>
                </div>
            </div>
            <div class="pd-field">
                <label class="pd-label" for="pdCashAmount">{{ __('amount', 'Amount') }} <span class="req">*</span></label>
                <div class="input-group"><span class="input-group-text">{{ $currency }}</span>
                    <input id="pdCashAmount" type="number" min="0" step="any" class="form-control" v-model="cashMove.amount"
                        :max="cashMove.type === 'out' ? cashInDrawer : null" :class="{ 'is-invalid': cashOutTooHigh || regErrors.cash }" @input="regErrors.cash = ''"
                        :aria-invalid="cashOutTooHigh" aria-describedby="pdCashDrawer" @keydown.enter.prevent="saveCashMove"></div>
                <div v-if="regErrors.cash" class="pd-error">{{ regErrors.cash }}</div>
                <div v-if="cashMove.type === 'out'" id="pdCashDrawer" class="pd-hint mt-1" :class="{ 'pd-neg': cashOutTooHigh }">
                    <span v-if="cashOutTooHigh" class="me-1">{{ __('pos_cash_out_not_enough', 'Not enough cash in the drawer.') }}</span>{{ __('pos_cash_in_drawer', 'Cash in drawer') }}: {{ $currency }}{{ $money(cashInDrawer) }}
                </div>
            </div>
            <div class="pd-field mb-0">
                <label class="pd-label" for="pdCashReason">{{ __('reason', 'Reason') }}</label>
                <input id="pdCashReason" type="text" class="form-control" v-model="cashMove.reason" maxlength="190"
                    :placeholder="cashMove.type === 'in' ? __('pos_cash_in_hint', 'Change added, float top-up…') : __('pos_cash_out_hint', 'Paid supplier, bank deposit…')">
            </div>
            <template #footer>
                <button type="button" class="pd-btn" @click="cashMove = null">{{ __('cancel', 'Cancel') }}</button>
                <button type="button" class="pd-btn pd-primary" :disabled="registerBusy || cashOutTooHigh" @click="saveCashMove">{{ __('save', 'Save') }}</button>
            </template>
        </pos-dialog>

        <!-- Close register -->
        <pos-dialog v-if="closeForm && register" :title="__('pos_close_register', 'Close register')" icon="bi bi-lock" width="440px" @close="closeForm = null">
            <div class="pd-summary mb-3">
                <span>{{ __('pos_opening_cash', 'Opening cash') }}</span><span>{{ $currency }}{{ $money(register.opening_cash) }}</span>
                <span>{{ __('pos_cash_sales', 'Cash sales') }}</span><span>{{ $currency }}{{ $money(register.cash_sales) }}</span>
                <span>{{ __('pos_cash_refunds', 'Cash refunds') }}</span><span>{{ Number(register.cash_refunds) > 0 ? '-' : '' }}{{ $currency }}{{ $money(register.cash_refunds) }}</span>
                <span>{{ __('pos_cash_in', 'Cash in') }} / {{ __('pos_cash_out', 'Cash out') }}</span><span>+{{ $money(register.cash_in) }} / -{{ $money(register.cash_out) }}</span>
                <span class="pd-strong">{{ __('pos_expected_cash', 'Expected cash') }}</span><span class="pd-strong">{{ $currency }}{{ $money(expectedCash) }}</span>
            </div>
            <div class="pd-field">
                <label class="pd-label" for="pdCounted">{{ __('pos_counted_cash', 'Counted cash') }} <span class="req">*</span></label>
                <div class="input-group"><span class="input-group-text">{{ $currency }}</span>
                    <input id="pdCounted" type="number" min="0" step="any" class="form-control" v-model="closeForm.counted_cash"
                        :class="{ 'is-invalid': regErrors.counted }" @input="regErrors.counted = ''"></div>
                <div v-if="regErrors.counted" class="pd-error">{{ regErrors.counted }}</div>
                <div v-if="closeDifference !== null" class="pd-hint mt-1" :class="closeDifference < 0 ? 'pd-neg' : (closeDifference > 0 ? 'pd-pos' : '')">
                    {{ __('pos_difference', 'Difference') }}: {{ closeDifference > 0 ? '+' : (closeDifference < 0 ? '-' : '') }}{{ $currency }}{{ $money(Math.abs(closeDifference)) }}
                </div>
            </div>
            <div class="pd-field mb-0">
                <label class="pd-label" for="pdCloseNote">{{ __('note', 'Note') }}</label>
                <textarea id="pdCloseNote" class="form-control" rows="2" v-model="closeForm.note" maxlength="500" :placeholder="__('pos_close_note_hint', 'Explain any difference (optional)')"></textarea>
            </div>
            <template #footer>
                <button type="button" class="pd-btn" @click="closeForm = null">{{ __('cancel', 'Cancel') }}</button>
                <button type="button" class="pd-btn pd-primary" :disabled="registerBusy" @click="closeRegister">{{ __('pos_close_register', 'Close register') }}</button>
            </template>
        </pos-dialog>

        <!-- Shift summary after closing -->
        <pos-dialog v-if="closedSummary" :title="__('pos_register_closed', 'Register closed')" icon="bi bi-check-circle" width="440px" locked>
            <div class="pd-summary">
                <span>{{ __('pos_opening_cash', 'Opening cash') }}</span><span>{{ $currency }}{{ $money(closedSummary.opening_cash) }}</span>
                <span>{{ __('pos_orders', 'Bills') }}</span><span>{{ closedSummary.orders_count }}</span>
                <span>{{ __('pos_total_sales', 'Total sales') }}</span><span>{{ $currency }}{{ $money(closedSummary.total_sales) }}</span>
                <span>{{ __('pos_total_refunds', 'Refunds') }}</span><span>{{ Number(closedSummary.total_refunds) > 0 ? '-' : '' }}{{ $currency }}{{ $money(closedSummary.total_refunds) }}</span>
                <span>{{ __('pos_expected_cash', 'Expected cash') }}</span><span>{{ $currency }}{{ $money(closedSummary.expected_cash) }}</span>
                <span>{{ __('pos_counted_cash', 'Counted cash') }}</span><span>{{ $currency }}{{ $money(closedSummary.counted_cash) }}</span>
                <span class="pd-strong">{{ __('pos_difference', 'Difference') }}</span>
                <span class="pd-strong" :class="closedSummary.difference < 0 ? 'pd-neg' : (closedSummary.difference > 0 ? 'pd-pos' : '')">{{ closedSummary.difference > 0 ? '+' : (closedSummary.difference < 0 ? '-' : '') }}{{ $currency }}{{ $money(Math.abs(closedSummary.difference)) }}</span>
            </div>
            <template #footer>
                <button type="button" class="pd-btn pd-primary" @click="exitPos"><i class="bi bi-box-arrow-left me-1" aria-hidden="true"></i>{{ __('pos_exit_after_close', 'Done, exit POS') }}</button>
            </template>
        </pos-dialog>

        <!-- Return / refund (Alt+R) -->
        <!-- Previous bill: the bills of this register session (or today's) -->
        <pos-bills v-if="showBills" :register-id="registerEnabled && register ? Number(register.id) : null" :opened-at="registerOpenedAt"
            :editable-ids="(previousOrders || []).map(o => Number(o.id))" :can-return="canSell" :can-edit="canEditBill" :show-seller="!isSellerUser"
            @close="showBills = false" @print="billsPrint" @return="billsReturn" @edit="billsEdit"></pos-bills>

        <pos-return v-if="showReturn" :order-id="returnOrderId" @close="closeReturn" @print="printReturnReceipt"
            @returned="refreshRegisterTotals(); getProducts()"></pos-return>

        <!-- Keyboard shortcuts (F1) -->
        <div v-if="showShortcuts" class="pos-shortcuts-backdrop" @click.self="showShortcuts = false">
            <div class="pos-shortcuts" role="dialog" aria-modal="true" :aria-label="__('pos_shortcuts', 'Keyboard shortcuts')">
                <div class="pos-shortcuts-head">
                    <h5 class="mb-0"><i class="bi bi-keyboard me-2" aria-hidden="true"></i>{{ __('pos_shortcuts', 'Keyboard shortcuts') }}</h5>
                    <button type="button" class="btn-close" @click="showShortcuts = false" :aria-label="__('close', 'Close')"></button>
                </div>
                <p class="pos-shortcuts-note">
                    <i class="bi bi-upc-scan me-1" aria-hidden="true"></i>{{ __('pos_scan_note', 'Scan a barcode at any time: no need to click a search box. The item goes straight into the bill.') }}
                </p>
                <div class="pos-shortcuts-grid">
                    <div v-for="sc in posShortcuts" :key="sc.label" class="pos-shortcut">
                        <span class="pos-shortcut-keys"><kbd v-for="k in sc.keys" :key="k" class="pos-kbd">{{ k }}</kbd></span>
                        <span>{{ sc.label }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- New customer, product details, add-ons, discount (F4), extra charges (F7) -->
        <pos-customer-dialog v-if="showCustomerDialog" :prefill="customerPrefill" @close="showCustomerDialog = false; customerPrefill = ''" @created="customerCreated"></pos-customer-dialog>
        <pos-product-dialog v-if="productDialog" :product="productDialog" :cart="cart" @close="productDialog = null" @add="addFromProductDialog"></pos-product-dialog>
        <pos-addon-dialog v-if="addonDialog" :product="addonDialog.product" :return-focus="addonReturnFocus(addonDialog.product)" @close="closeAddonDialog" @confirm="confirmAddons"></pos-addon-dialog>
        <pos-discount-dialog v-if="showDiscount" :discount="discount" :subtotal="totals.subtotal" @close="showDiscount = false"
            @apply="applyDiscount" @clear="clearDiscount"></pos-discount-dialog>
        <pos-charges-dialog v-if="showCharges" :charges="additionalCharges" @close="showCharges = false"
            @apply="applyAdditionalCharges" @clear="clearAdditionalCharges"></pos-charges-dialog>
    </div>
</template>

<script>
import { applySidebarMode, cycleSidebarMode } from '../../utils/sidebarMode';
import posKeyboard from './pos/posKeyboard';
import posCash from './pos/posCash';
import posUi from './pos/posUi';
import posRegister from './pos/posRegister';
import posCart, { newTab } from './pos/posCart';
import posOrder from './pos/posOrder';
import PosProductDialog from './pos/PosProductDialog.vue';
import PosAddonDialog from './pos/PosAddonDialog.vue';
import PosDiscountDialog from './pos/PosDiscountDialog.vue';
import PosChargesDialog from './pos/PosChargesDialog.vue';
import PosCustomerDialog from './pos/PosCustomerDialog.vue';

// The POS shows short toasts at the top right; the panel's own toast settings come back when it closes.
const POS_TOASTR = {
    closeButton: true, debug: false, newestOnTop: true, progressBar: true, positionClass: 'toast-top-right',
    preventDuplicates: false, onclick: null, showDuration: '300', hideDuration: '1000', timeOut: '3000',
    extendedTimeOut: '1000', showEasing: 'swing', hideEasing: 'linear', showMethod: 'fadeIn', hideMethod: 'fadeOut',
};

export default {
    mixins: [posCart, posOrder, posKeyboard, posCash, posUi, posRegister],
    components: { PosProductDialog, PosAddonDialog, PosDiscountDialog, PosChargesDialog, PosCustomerDialog },
    data() {
        return {
            // Products
            products: [],
            categories: [],
            selectedCategory: '',
            searchTerm: '',
            loading: false,
            searchTimeout: null,          // product search (typing)
            currentPage: 1,
            perPage: 12,
            paginationInfo: { total: 0, from: 0, to: 0, last_page: 1 },

            // Customer menu
            filteredUsers: [],
            customerSearchTerm: '',
            customerSearchedTerm: '', // term of the last finished search (drives the "no match" row)
            customerPrefill: '',      // typed text handed to the new-customer dialog
            customerSearchTimeout: null,  // customer search (typing), apart from the product search

            // Dialogs
            showCustomerDialog: false,
            productDialog: null,          // product shown in the details dialog
            addonDialog: null,            // { product, variant } while add-ons are chosen
            showDiscount: false,
            showCharges: false,

            storeName: '',
        };
    },
    created() {
        this.getCategories();
        this.getProducts();
        this.loadTabsFromStorage();
        this.loadPreviousOrders();
        this.fetchStoreName();
        document.body.classList.add('pos-active');
    },
    mounted() {
        // The side menu follows the panel's Show / Minimize / Hide choice (utils/sidebarMode), as on every other page.
        applySidebarMode();
        if (typeof toastr !== 'undefined') {
            this._toastrBefore = { ...toastr.options };
            toastr.options = { ...POS_TOASTR };
        }
    },
    beforeUnmount() {
        this.saveTabsToStorage();
        clearTimeout(this.searchTimeout);
        clearTimeout(this.customerSearchTimeout);
        this._productsReq = -1;
        this._customersReq = -1;
        if (typeof toastr !== 'undefined' && this._toastrBefore) toastr.options = this._toastrBefore;
        document.body.classList.remove('pos-active');
        // Back to the side menu mode the user chose for the panel (Show / Minimize / Hide).
        applySidebarMode();
    },
    computed: {
        // A finished search for the current text found nobody
        customerNoMatch() {
            const term = String(this.customerSearchTerm || '').trim();
            return term.length >= 2 && this.customerSearchedTerm === term && !(this.filteredUsers || []).length;
        },
    },
    methods: {
        /** ☰: the panel's own menu button (hidden header): Show -> Minimize -> Hide on desktop, the drawer on small screens. */
        scrollToCart() {
            const cart = this.$el && this.$el.querySelector ? this.$el.querySelector('.pk-cart') : null;
            if (cart) cart.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },
        posToggleSidebar() {
            const burger = document.querySelector('.burger-btn');
            if (burger) burger.click();
            else cycleSidebarMode();
        },

        // ------------------------------------------------------------------ products
        getCategories() {
            axios.get('/api/seller/pos/categories')
                .then(response => {
                    if (response.data.status) this.categories = response.data.data;
                })
                .catch(() => {
                    this.$swal.fire({ title: this.__('error'), text: this.__('something_went_wrong'), icon: 'error' });
                });
        },
        /** One page of products with the search, category, stock filter and sort; an older answer never replaces a newer one. */
        getProducts() {
            const req = this._productsReq = (this._productsReq || 0) + 1;
            this.loading = true;
            const params = { page: this.currentPage, per_page: this.perPage };
            if (this.selectedCategory) params.category_id = this.selectedCategory;
            if (this.searchTerm.trim() !== '') params.search = this.searchTerm.trim();
            this._searchedTerm = params.search || '';   // the scan box puts its text back without a new search (posKeyboard)
            if (this.stockFilter) params.stock = this.stockFilter;
            if (this.sortBy) params.sort = this.sortBy;

            axios.get('/api/seller/pos/products', { params })
                .then(response => {
                    if (req !== this._productsReq) return;
                    if (response.data.status) {
                        this.products = response.data.data;
                        const meta = response.data.meta || {};
                        this.paginationInfo = { total: meta.total, from: meta.from || 0, to: meta.to || 0, last_page: meta.last_page || 1 };
                    }
                })
                .catch(() => {
                    if (req !== this._productsReq) return;
                    this.$swal.fire({ title: this.__('error'), text: this.__('something_went_wrong'), icon: 'error' });
                })
                .finally(() => { if (req === this._productsReq) this.loading = false; });
        },
        debounceSearch() {
            clearTimeout(this.searchTimeout);
            this.searchTimeout = setTimeout(() => {
                this.currentPage = 1;
                this.getProducts();
            }, 500);
        },

        // ------------------------------------------------------------------ product details and add-ons
        viewProductDetails(product) {
            this.productDialog = product;
        },
        /** A size tile in the product dialog: add it (add-ons are asked first when the product has them). */
        addFromProductDialog(variant, qty) {
            const product = this.productDialog;
            if (!product || !this.isVariantUsable(product, variant)) return;
            if (product.addon_groups && product.addon_groups.length) {
                this.productDialog = null;
                this.pendingQty = qty;
                this.openAddonDialog(product, variant);
                return;
            }
            if (this.pushVariantToCart(product, variant, [], qty) === false) return;
            this.productDialog = null;
            this.posResetQty();   // the dialog's own quantity was used; a "5 *" typed before is not kept for the next scan
            this.posFlashVariant(variant.id);
        },
        isVariantUsable(product, v) {
            return Number(v.status) !== 0 && (product.is_unlimited_stock || Number(v.stock) > 0);
        },
        openAddonDialog(product, variant) {
            this.addonDialog = { product, variant };
        },
        /** Focus after the add-ons dialog when nothing kept it (e.g. it replaced product details): the card, else the scan box. */
        addonReturnFocus(product) {
            const id = product && Number(product.id);
            return [id ? `.pk-card[data-pid="${id}"] .pk-card-hit` : '', '.pk-scan input'];
        },
        /** Add-ons dialog closed without adding: the quantity multiplier is not kept for the next item. */
        closeAddonDialog() {
            this.addonDialog = null;
            this.posResetQty();
        },
        confirmAddons(addons) {
            const { product, variant } = this.addonDialog || {};
            this.addonDialog = null;
            if (product) this.pushVariantToCart(product, variant, addons, this.posTakeQty());
            this.posResetQty();
        },

        // ------------------------------------------------------------------ discount and extra charges
        showDiscountModal() {
            if (this.cart.length) this.showDiscount = true;
        },
        applyDiscount(value) {
            this.discount = { percentage: Number(value.percentage) || 0, amount: Number(value.amount) || 0 };
            this.saveTabsToStorage();
            this.showDiscount = false;
        },
        clearDiscount() {
            this.clearDiscountSilent();
            this.showDiscount = false;
        },
        showAdditionalChargeModal() {
            if (this.cart.length) this.showCharges = true;
        },
        applyAdditionalCharges(charges) {
            this.additionalCharges = charges;
            this.saveTabsToStorage();
            this.showCharges = false;
        },
        clearAdditionalCharges() {
            this.clearAdditionalChargesSilent();
            this.showCharges = false;
        },

        // ------------------------------------------------------------------ customer
        searchCustomers() {
            clearTimeout(this.customerSearchTimeout);
            const term = String(this.customerSearchTerm || '').trim();
            this.customerSearchedTerm = '';
            if (term.length < 2) {
                this._customersReq = (this._customersReq || 0) + 1; // a slower earlier answer is dropped
                this.filteredUsers = [];
                return;
            }
            this.customerSearchTimeout = setTimeout(() => {
                const req = this._customersReq = (this._customersReq || 0) + 1;
                axios.get('/api/seller/pos/users', { params: { search: term } })
                    .then(response => {
                        if (req !== this._customersReq) return;
                        this.filteredUsers = response.data.status ? (response.data.data || []) : [];
                        this.customerSearchedTerm = term;
                    })
                    .catch(() => {
                        // the menu keeps the walk-in choice
                        if (req === this._customersReq) this.showError(this.__('something_went_wrong', 'Something went wrong'));
                    });
            }, 300);
        },
        registerFromSearch() {
            this.customerPrefill = String(this.customerSearchTerm || '').trim();
            this.showCustomerMenu = false;
            this.showCustomerDialog = true;
        },
        selectUser(user) {
            this.selectedUser = user;
            this.customerSearchTerm = user.name;
            this.saveTabsToStorage();
        },
        selectCashSale() {
            this.selectedUser = null;
            this.customerSearchTerm = '';
            this.saveTabsToStorage();
        },
        customerCreated(user) {
            // A customer registered here is a POS customer: the bill links it only with user_type "pos".
            this.selectedUser = { ...user, user_type: (user && user.user_type) || 'pos' };
            this.saveTabsToStorage();
            this.showCustomerDialog = false;
        },
        fetchStoreName() {
            axios.get('/api/seller/pos/store-name')
                .then(response => {
                    if (response.data.status) this.storeName = response.data.data.store_name;
                })
                .catch(() => { /* the user menu shows the login name only */ });
        },

        /** Previous bills: while a previous bill is being edited the button leaves it; otherwise it lists this session's bills. */
        togglePreviousBill() {
            this.loadPreviousOrders();
            if (this.viewingPreviousOrder) {
                this.viewingPreviousOrder = false;
                this.currentViewingOrder = null;
                return;
            }
            this.showBills = true;
        },
        /** Leave the POS. Held bills (tabs with items) stay saved on this device, as on logout; ask only when some exist. */
        confirmExit() {
            this.saveTabsToStorage();
            const leave = () => {
                // Back to the dashboard with a full load (restores the side menu).
                window.location.href = '/seller/dashboard';
            };
            const held = (this.tabs || []).filter(t => t && Array.isArray(t.cart) && t.cart.length).length;
            if (!held) { leave(); return; }
            this.$swal.fire({
                title: this.__('pos_exit_title', 'Leave the POS?'),
                text: (held === 1
                    ? this.__('pos_exit_held_one', '1 held bill stays saved on this device. Open the POS again to finish it.')
                    : this.__('pos_exit_held_many', ':count held bills stay saved on this device. Open the POS again to finish them.'))
                    .replace(':count', held),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: this.__('pos_exit_confirm', 'Leave POS'),
                cancelButtonText: this.__('cancel'),
            }).then((result) => {
                if (result.isConfirmed) leave();
            });
        },
    },
};
</script>

<style>
/* POS shortcuts panel (F1): light close icon in the dark theme */
body.theme-dark .pos-shortcuts .btn-close {
    filter: invert(1) grayscale(1) brightness(2);
}

body.pos-active header {
    display: none !important;
}

/* The seller side menu stays as its minimized icon rail (body.sidebar-mini, set by the POS); #main keeps the rail's margin. */
body.pos-active #main {
    padding: 0 !important;
    margin-top: 0 !important;
    margin-bottom: 0 !important;
}
body.pos-active .figma-footer {
    display: none !important;
}
body.pos-active .main-content {
    padding: 0 !important;
    margin: 0 !important;
    min-height: 0 !important;
}

/* The fixed announcement banner sits over the top of the page. Push the POS page itself down by the
   banner's height (36px until the container publishes the real --banner-h) so the header row is never covered. */
html:has(.global-announcement-banner) body.pos-active #main {
    margin-top: 0 !important;
}

body.pos-active .fullscreen-pos {
    margin-top: var(--banner-h, 36px);
}
body:not(:has(.global-announcement-banner)).pos-active .fullscreen-pos {
    margin-top: 0;
}
/* A header button's tooltip (it stays after a tap) must not cover the menu that button opened */
body:has(.pk-top-end .pk-menu) .tooltip { display: none; }
</style>

<style scoped>
/* Sort drop-down (the size of the small Bootstrap select; height from .pk-sort) */
.form-select-sm {
    font-size: 0.8rem;
    padding: 0.25rem 0.5rem;
    height: 30px;
}

/* ---------- Scanner / shortcuts / cash (pos/posKeyboard.js, pos/posCash.js) ---------- */
.pos-chip {
    display: inline-flex; align-items: center; gap: 6px; max-width: 260px; height: 32px; padding: 0 12px;
    border: 1px solid var(--ui-border); border-radius: 999px; background: var(--ui-surface-muted);
    color: var(--ui-text-muted); font-size: 12px; font-weight: 600; white-space: nowrap;
    transition: background-color .15s ease, color .15s ease, border-color .15s ease;
}
.pos-chip i { font-size: 15px; }
.pos-chip-text { overflow: hidden; text-overflow: ellipsis; }
.pos-chip-hint { margin-inline-start: 2px; opacity: .7; }
.pos-chip.is-busy { color: var(--theme-primary-600); border-color: var(--theme-primary-500); }
.pos-chip.is-ok { color: var(--ui-text); border-color: color-mix(in srgb, var(--theme-success-500) 55%, var(--ui-border)); background: color-mix(in srgb, var(--theme-success-500) 12%, var(--ui-surface)); }
.pos-chip.is-ok i { color: var(--theme-success-500); }
.pos-chip.is-err { color: var(--ui-text); border-color: color-mix(in srgb, var(--theme-error-500) 55%, var(--ui-border)); background: color-mix(in srgb, var(--theme-error-500) 12%, var(--ui-surface)); }
.pos-chip.is-err i { color: var(--theme-error-500); }
.pos-chip.is-qty { color: var(--theme-primary-600); border-color: var(--theme-primary-500); background: var(--ui-primary-soft); }

.pos-kbd {
    display: inline-block; min-width: 20px; padding: 1px 5px; margin-inline-start: 4px;
    border: 1px solid var(--ui-border-strong); border-bottom-width: 2px; border-radius: 5px;
    background: var(--ui-surface-muted); color: var(--ui-text-muted);
    font: 600 10px/1.4 var(--ui-font, inherit); text-align: center; vertical-align: middle;
}

/* Cart line chosen with the arrow keys / just scanned */

/* Cash tendering */
.pos-cash {
    padding: 12px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius); background: var(--ui-surface-muted);
}
.pos-cash .input-group-text { background: var(--ui-surface); color: var(--ui-text-muted); border-color: var(--ui-border-strong); }
.pos-cash .form-control { border-color: var(--ui-border-strong); font-weight: 600; }
.pos-cash-quick { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.pos-cash-btn {
    border: 1px solid var(--ui-border-strong) !important; background: var(--ui-surface) !important; color: var(--ui-text) !important;
    font-weight: 600; padding: 4px 10px;
}
.pos-cash-btn:hover { border-color: var(--theme-primary-500) !important; color: var(--theme-primary-600) !important; }
.pos-cash-btn:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.pos-cash-change {
    display: flex; justify-content: space-between; align-items: center; margin-top: 10px; padding: 8px 12px;
    border-radius: var(--ui-radius-sm); font-size: 14px;
}
.pos-cash-change strong { font-size: 18px; }
.pos-cash-change.is-ok { background: color-mix(in srgb, var(--theme-success-500) 14%, var(--ui-surface)); color: var(--ui-heading); border: 1px solid color-mix(in srgb, var(--theme-success-500) 45%, var(--ui-border)); }
.pos-cash-change.is-short { background: color-mix(in srgb, var(--theme-error-500) 12%, var(--ui-surface)); color: var(--ui-heading); border: 1px solid color-mix(in srgb, var(--theme-error-500) 45%, var(--ui-border)); }

/* Shortcuts panel (F1) */
.pos-shortcuts-backdrop {
    position: fixed; inset: 0; z-index: 1060; display: flex; align-items: center; justify-content: center; padding: 16px;
    background: rgba(15, 23, 42, .45);
}
.pos-shortcuts {
    width: min(720px, 100%); max-height: calc(100vh - 32px); overflow: auto; padding: 18px 20px;
    background: var(--ui-surface); color: var(--ui-text); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg);
    box-shadow: 0 24px 60px rgba(0, 0, 0, .3);
}
.pos-shortcuts-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
.pos-shortcuts-head h5 { color: var(--ui-heading); font-weight: 700; }
.pos-shortcuts-note { font-size: 13px; color: var(--ui-text-muted); margin-bottom: 12px; }
.pos-shortcuts-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 6px 18px; }
.pos-shortcut {
    display: flex; align-items: center; gap: 10px; padding: 6px 0; border-bottom: 1px solid var(--ui-border); font-size: 13px;
}
.pos-shortcut-keys { flex: 0 0 auto; min-width: 104px; }
.pos-shortcut-keys .pos-kbd { margin-inline-start: 0; margin-inline-end: 4px; font-size: 11px; }
.pos-shortcut > span:last-child { min-width: 0; }
@media (max-width: 575.98px) {
    .pos-shortcuts-backdrop { padding: 10px; }
    .pos-shortcuts { padding: 14px; max-height: calc(100vh - 20px); }
    .pos-shortcuts-grid { gap: 0; }
    /* keys on top, what they do underneath: nothing is squeezed into a narrow column */
    .pos-shortcut { flex-direction: column; align-items: flex-start; gap: 4px; padding: 8px 0; }
    .pos-shortcut-keys { min-width: 0; display: flex; flex-wrap: wrap; gap: 4px; }
    .pos-shortcut-keys .pos-kbd { margin: 0; }
}

/* =====================================================================================================================
   POS (pk-*), laid out like the reference: icon rail | header / products + cart / footer bar.
   Theme variables only (light and dark), RTL-safe.
   ===================================================================================================================== */
.pk {
    display: flex; height: calc(100vh - var(--banner-h, 36px)); min-height: 560px; color: var(--ui-text);
    background: var(--ui-surface); position: relative;
}
.pk-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 12px; padding: 10px 14px 0; }

/* ---------- Buttons ---------- */
.pk-btn {
    display: inline-flex; align-items: center; gap: 7px; height: 40px; padding: 0 13px; white-space: nowrap;
    border: 1px solid var(--ui-border-strong); border-radius: 10px; background: var(--ui-surface); color: var(--ui-heading);
    font-size: 14px; font-weight: 600; transition: border-color .15s ease, color .15s ease, background-color .15s ease;
}
.pk-btn:hover:not(:disabled) { border-color: var(--theme-primary-500); color: var(--theme-primary-600); }
.pk-btn:focus-visible, .pk-card:has(.pk-card-hit:focus-visible), .pk-chip:focus-visible, .pk-seg button:focus-visible,
.pk-paynow:focus-visible, .pk-pay-methods button:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.pk-btn:disabled { opacity: .5; cursor: not-allowed; }
/* A mouse click leaves no focus ring; keyboard focus still shows the outline (:focus-visible above). */
.pk button:focus:not(:focus-visible), .pk [role="button"]:focus:not(:focus-visible) { outline: none; box-shadow: none; }
.pk-btn i, .pk-chip i, .pk-seg i { line-height: 1; font-size: 15px; }
.pk-btn.active { border-color: var(--theme-primary-500); background: var(--ui-primary-soft); color: var(--theme-primary-600); }
.pk-btn.is-off { color: var(--ui-text-muted); }
.pk-icon { width: 40px; padding: 0; justify-content: center; font-size: 17px; }
.pk-accent { color: var(--theme-primary-600); }
.pk-danger { color: var(--theme-error-500) !important; }
.pk-muted { color: var(--ui-text-muted); }
.pk-ellipsis { overflow: hidden; text-overflow: ellipsis; max-width: 160px; }
.pk-mono { letter-spacing: .02em; }
.pk .pos-kbd { margin-inline-start: 2px; }

/* ---------- Header ---------- */
.pk-top { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.pk-scan {
    flex: 1 1 360px; display: flex; align-items: center; gap: 8px; height: 44px; min-width: 0; padding: 0 4px 0 14px;
    border: 2px solid var(--theme-primary-500); border-radius: 10px; background: var(--ui-surface);
}
.pk-scan-icon { font-size: 19px; color: var(--theme-primary-600); }
.pk-scan-input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; color: var(--ui-text); font-size: 16px; }
.pk-scan-input::placeholder { color: var(--ui-text-muted); }
.pk-scan .pos-chip { height: 26px; padding: 0 9px; max-width: 180px; }
.pk-scan-add {
    height: 34px; padding: 0 16px; border: 0; border-radius: 8px;
    background: var(--ui-surface-muted); color: var(--ui-heading); font-weight: 600; font-size: 14px;
}
.pk-scan-add:hover { background: var(--ui-primary-soft); color: var(--theme-primary-600); }
.pk-customer, .pk-drop { position: relative; }
.pk-caret { font-size: 11px; color: var(--ui-text-muted); }
.pk-menu {
    position: absolute; top: calc(100% + 6px); inset-inline-start: 0; z-index: 1050; width: 300px; padding: 8px;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 12px; box-shadow: 0 16px 40px rgba(0, 0, 0, .18);
}
.pk-menu-end { inset-inline-start: auto; inset-inline-end: 0; width: 240px; }
.pk-sound-menu { width: 170px; }
.pk-menu .form-control { height: 36px; font-size: 13px; }
.pk-menu-list { max-height: 260px; overflow: auto; margin-top: 6px; }
.pk-menu-item {
    display: flex; align-items: center; gap: 8px; width: 100%; padding: 8px 10px; border: 0; border-radius: 8px;
    background: transparent; color: var(--ui-text); font-size: 13px; text-align: start;
}
.pk-menu-item:hover, .pk-menu-item.active { background: var(--ui-surface-muted); }
.pk-menu-item.active { color: var(--theme-primary-600); font-weight: 600; }
.pk-menu-sep { height: 1px; margin: 4px 6px; background: var(--ui-border); }
/* Customer search: hint, phone + POS / registered tag per row, "no match" register row */
.pk-cust-hint { margin-top: 6px; font-size: 11.5px; line-height: 1.35; color: var(--ui-text-muted); }
.pk-cust-main { display: flex; flex-direction: column; min-width: 0; flex: 1; line-height: 1.3; }
.pk-cust-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pk-cust-phone { font-size: 11.5px; color: var(--ui-text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pk-cust-tag {
    flex: none; padding: 1px 7px; border-radius: 999px; font-size: 10.5px; font-weight: 700; border: 1px solid;
}
.pk-cust-tag.is-pos {
    color: var(--theme-primary-700); background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-primary-500) 35%, transparent);
}
.pk-cust-tag.is-reg {
    color: var(--theme-info-700); background: color-mix(in srgb, var(--theme-info-500) 12%, transparent);
    border-color: color-mix(in srgb, var(--theme-info-500) 35%, transparent);
}
.pk-cust-new { margin-top: 4px; border-top: 1px dashed var(--ui-border-strong); border-radius: 0 0 8px 8px; color: var(--theme-primary-600); }
.pk-cust-new .pk-cust-name { font-weight: 600; }
/* the dark text reset would make these spans plain white */
:global(body.theme-dark) .pk-cust-phone, :global(body.theme-dark) .pk-cust-hint { color: var(--ui-text-muted) !important; }
:global(body.theme-dark) .pk-cust-tag.is-pos { color: var(--theme-primary-700) !important; }
:global(body.theme-dark) .pk-cust-tag.is-reg { color: var(--theme-info-700) !important; }
:global(body.theme-dark) .pk-cust-new .pk-cust-name { color: var(--theme-primary-600) !important; }
.pk-lang-code { min-width: 26px; font-size: 11px; font-weight: 700; color: var(--ui-text-muted); }
.pk-top-end { display: flex; align-items: center; gap: 8px; margin-inline-start: auto; }
.pk-user { padding: 0 12px 0 6px; }
.pk-avatar {
    width: 28px; height: 28px; flex: none; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%;
    background: var(--theme-primary-500); color: #fff; font-size: 13px; font-weight: 700;
}
.pk-user-head { display: flex; flex-direction: column; padding: 6px 10px 10px; margin-bottom: 4px; border-bottom: 1px solid var(--ui-border); }
.pk-user-head strong { color: var(--ui-heading); font-size: 14px; max-width: 100%; }
.pk-user-head small { color: var(--ui-text-muted); max-width: 100%; }

/* ---------- Main: products | cart ---------- */
.pk-main { flex: 1; min-height: 0; display: grid; grid-template-columns: minmax(0, 1fr) 440px; gap: 14px; }
.pk-layout-left .pk-main { grid-template-columns: 440px minmax(0, 1fr); }
.pk-layout-left .pk-cart { order: -1; }
.pk-layout-wide .pk-main { grid-template-columns: minmax(0, 1fr) minmax(440px, 46%); }
.pk-products, .pk-cart { display: flex; flex-direction: column; min-height: 0; }
.pk-products { gap: 12px; }
.pk-cart { background: var(--ui-surface); border: 1px solid var(--ui-border-strong); border-radius: 14px; overflow: hidden; }
.pk-chips { display: flex; gap: 8px; overflow-x: auto; padding: 2px 2px 4px; scrollbar-width: thin; }
.pk-chip {
    flex: none; display: inline-flex; align-items: center; gap: 7px; height: 40px; padding: 0 16px;
    border: 1px solid var(--ui-border-strong); border-radius: 999px; background: var(--ui-surface); color: var(--ui-heading);
    font-size: 14px; font-weight: 600;
}
.pk-chip:hover { border-color: var(--theme-primary-500); }
.pk-chip.active { background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; }
.pk-chip-count { font-size: 12px; font-weight: 600; opacity: .7; }
.pk-filters { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.pk-filters-end { display: flex; align-items: center; gap: 8px; }
.pk-seg { display: inline-flex; padding: 3px; gap: 2px; border: 1px solid var(--ui-border-strong); border-radius: 10px; background: var(--ui-surface-muted); }
.pk-seg button {
    height: 30px; padding: 0 12px; border: 0; border-radius: 7px; background: transparent; color: var(--ui-text-muted);
    font-size: 14px; font-weight: 500;
}
.pk-seg button.active { background: var(--ui-surface); color: var(--ui-heading); font-weight: 600; box-shadow: 0 1px 3px rgba(0, 0, 0, .14); }
.pk-seg-icons button { width: 34px; padding: 0; font-size: 15px; }
.pk-sort { width: auto; min-width: 170px; height: 38px; border-color: var(--ui-border-strong); border-radius: 10px; background-color: var(--ui-surface); color: var(--ui-text) !important; }
.pk-grid-wrap { flex: 1; min-height: 0; overflow: auto; padding: 2px; }
.pk-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(168px, 1fr)); gap: 12px; }
.pk-pager { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.pk-empty {
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; padding: 40px 12px;
    color: var(--ui-text-muted); text-align: center;
}
.pk-empty i { display: block; font-size: 34px; line-height: 1; height: 34px; margin-bottom: 8px; position: static; }
.pk-empty p { font-weight: 600; color: var(--ui-text); }

/* Product card: whole card adds to the bill */
.pk-card {
    position: relative; display: flex; flex-direction: column; overflow: hidden; cursor: pointer; user-select: none;
    border: 1px solid var(--ui-border-strong); border-radius: 12px; background: var(--ui-surface);
    transition: border-color .15s ease, box-shadow .15s ease, transform .1s ease;
}
.pk-card-hit {
    position: absolute; inset: 0; z-index: 0; width: 100%; height: 100%; margin: 0; padding: 0;
    border: 0; border-radius: inherit; background: transparent; pointer-events: none;
}
.pk-card-hit:focus, .pk-card-hit:focus-visible { outline: none; box-shadow: none; }
.pk-card:hover { border-color: var(--theme-primary-500); box-shadow: 0 6px 18px rgba(0, 0, 0, .08); }
.pk-card:active { transform: scale(.98); }
.pk-card.is-out { opacity: .55; cursor: not-allowed; }
.pk-card-img {
    position: relative; height: 114px; flex: none; overflow: hidden; display: flex; align-items: center; justify-content: center;
    background: color-mix(in srgb, var(--theme-primary-500) 6%, var(--ui-surface));
}
.pk-card-img::before {
    content: ""; position: absolute; width: 104px; height: 104px; border-radius: 50%; top: 50%; left: 50%; transform: translate(-50%, -50%);
    background: color-mix(in srgb, var(--theme-primary-500) 12%, var(--ui-surface));
}
.pk-card-img img { position: relative; display: block; max-width: 78%; max-height: 96px; object-fit: contain; border-radius: 8px; }
.pk-badge { position: absolute; z-index: 1; padding: 1px 8px; border-radius: 6px; font-size: 12px; font-weight: 700; line-height: 1.6; }
.pk-badge-off { top: 8px; inset-inline-start: 8px; background: var(--theme-primary-500); color: #fff; }
.pk-badge-new { top: 8px; inset-inline-start: 8px; background: var(--ui-surface); color: var(--ui-heading); border: 1px solid var(--ui-border); }
.pk-badge-cart { bottom: 8px; inset-inline-start: 8px; background: var(--theme-primary-700, var(--theme-primary-600)); color: #fff; }
.pk-info {
    position: absolute; top: 8px; inset-inline-end: 8px; z-index: 1; width: 26px; height: 26px; padding: 0; line-height: 1;
    display: inline-flex; align-items: center; justify-content: center; border-radius: 50%;
    border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); font-size: 15px; opacity: .9;
}
.pk-info:hover { border-color: var(--theme-primary-500); color: var(--theme-primary-600); opacity: 1; }
.pk-card-body { display: flex; flex-direction: column; gap: 2px; padding: 10px 11px 11px; flex: 1; min-height: 112px; }
.pk-card-name { font-size: 15px; font-weight: 600; color: var(--ui-heading); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pk-card-sub { font-size: 12.5px; color: var(--ui-text-muted); min-height: 18px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-transform: uppercase; }
.pk-stock { display: flex; align-items: center; gap: 6px; font-size: 12.5px; color: var(--ui-text-muted); }
.pk-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--theme-success-500); flex: none; }
.pk-stock.is-low .pk-dot { background: var(--theme-warn-500, #f59e0b); }
.pk-stock.is-low { color: var(--theme-warn-500, #f59e0b); }
.pk-stock.is-out .pk-dot { background: var(--theme-error-500); }
.pk-stock.is-out { color: var(--theme-error-500); }
.pk-card-foot { display: flex; align-items: flex-end; justify-content: space-between; gap: 6px; margin-top: auto; padding-top: 6px; }
.pk-price { display: flex; flex-direction: column; line-height: 1.15; }
.pk-price strong { font-size: 17px; font-weight: 700; color: var(--ui-heading); }
.pk-was { font-size: 12px; color: var(--ui-text-muted); text-decoration: line-through; }
.pk-options { border: 0; background: transparent; color: var(--theme-primary-600); font-size: 13px; font-weight: 600; padding: 0 0 2px; white-space: nowrap; }
.pk-options i { font-size: 11px; }
.pk-plus {
    display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 9px;
    background: var(--ui-primary-soft); color: var(--theme-primary-600); font-size: 22px;
}
.pk-card:hover .pk-plus { background: var(--theme-primary-500); color: #fff; }
.pk-step {
    display: inline-flex; align-items: center; height: 32px; border-radius: 9px; overflow: hidden;
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 30%, var(--ui-border-strong));
    background: color-mix(in srgb, var(--theme-primary-500) 7%, var(--ui-surface));
}
.pk-step button { width: 28px; height: 100%; border: 0; background: transparent; color: var(--theme-primary-600); font-size: 17px; font-weight: 600; }
.pk-step button:hover { background: var(--ui-primary-soft); }
.pk-step span, .pk-step input {
    min-width: 22px; width: 30px; text-align: center; font-weight: 600; font-size: 14px; color: var(--ui-heading);
    border: 0; background: transparent; -moz-appearance: textfield;
}
.pk-step input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

.pk-skel-card { cursor: default; pointer-events: none; }
.pk-skel {
    display: block; border-radius: 6px;
    background: linear-gradient(90deg, var(--ui-surface-muted) 0%, color-mix(in srgb, var(--ui-border) 70%, var(--ui-surface)) 50%, var(--ui-surface-muted) 100%);
    background-size: 200% 100%; animation: pk-shimmer 1.2s ease-in-out infinite;
}
.pk-skel-img { position: relative; width: 84px; height: 84px; border-radius: 50%; }
.pk-skel-line { height: 13px; margin: 3px 0; }
.pk-skel-sm { height: 10px; }
.pk-skel-price { width: 70px; height: 18px; }
.pk-skel-btn { width: 34px; height: 34px; border-radius: 9px; }
@keyframes pk-shimmer { 0% { background-position: 100% 0; } 100% { background-position: -100% 0; } }
.pk-list .pk-skel-img { width: 46px; height: 46px; }
.pk-list .pk-skel-card .pk-card-body > .pk-skel-line { flex: 0 0 auto; margin: 0; }
@media (prefers-reduced-motion: reduce) { .pk-skel { animation: none; } }

/* List view */
.pk-list .pk-grid { grid-template-columns: 1fr; gap: 6px; }
.pk-list .pk-card { flex-direction: row; align-items: center; }
.pk-list .pk-card-img { width: 64px; height: 64px; flex: none; margin: 6px; border-radius: 10px; }
.pk-list .pk-card-img::before { width: 50px; height: 50px; }
.pk-list .pk-card-img img { max-height: 52px; }
.pk-list .pk-badge, .pk-list .pk-info { display: none; }
.pk-list .pk-card-body { flex-direction: row; flex-wrap: wrap; align-items: center; gap: 2px 14px; padding: 8px 12px; min-height: 0; min-width: 0; }
.pk-list .pk-card-name { flex: 1 1 180px; min-width: 0; }
.pk-list .pk-card-sub, .pk-list .pk-stock { flex: 0 1 140px; min-width: 0; }
.pk-list .pk-card-foot { margin: 0 0 0 auto; padding: 0; align-items: center; gap: 14px; }
@media (max-width: 767.98px) {
    .pk-list .pk-grid { grid-template-columns: minmax(0, 1fr); }
    .pk-list .pk-card-body { gap: 2px 10px; padding: 6px 10px; }
    .pk-list .pk-card-name { flex-basis: 100%; }
    .pk-list .pk-card-foot { flex: 1 1 100%; justify-content: space-between; margin: 0; }
}

/* ---------- Cart ---------- */
.pk-cart-head { display: flex; align-items: center; gap: 8px; padding: 14px 14px 12px; border-bottom: 1px solid var(--ui-border); }
.pk-cart-head h2 { margin: 0; font-size: 19px; font-weight: 700; color: var(--ui-heading); }
.pk-count {
    min-width: 22px; height: 22px; padding: 0 6px; border-radius: 11px; display: inline-flex; align-items: center; justify-content: center;
    background: var(--theme-primary-500); color: #fff; font-size: 12px; font-weight: 700;
}
.pk-bill { font-size: 13px; color: var(--ui-text-muted); font-weight: 500; }
.pk-link { display: inline-flex; align-items: center; gap: 5px; border: 0; background: transparent; font-size: 13px; font-weight: 500; padding: 4px 6px; border-radius: 6px; }
.pk-link:hover:not(:disabled) { color: var(--theme-primary-600); background: var(--ui-surface-muted); }
.pk-link:disabled { opacity: .5; }
.pk-lines { flex: 1; min-height: 80px; overflow: auto; }
.pk-line {
    display: grid; grid-template-columns: 38px minmax(0, 1fr) auto auto 22px; align-items: center; gap: 10px;
    padding: 9px 14px; border-bottom: 1px solid var(--ui-border); cursor: pointer;
}
.pk-line:hover { background: var(--ui-surface-muted); }
/* Line chosen with the arrow keys / just added */
.pk-line.is-selected { background: var(--ui-primary-soft); box-shadow: inset 3px 0 0 var(--theme-primary-500); }
[dir="rtl"] .pk-line.is-selected { box-shadow: inset -3px 0 0 var(--theme-primary-500); }
.pk-line.is-flash { animation: pk-flash .9s ease; }
@keyframes pk-flash {
    0% { background: color-mix(in srgb, var(--theme-success-500) 30%, var(--ui-surface)); }
    100% { background: var(--ui-primary-soft); }
}
@media (prefers-reduced-motion: reduce) { .pk-line.is-flash { animation: none; } }
.pk-line-img {
    width: 38px; height: 38px; border-radius: 9px; object-fit: contain; padding: 3px;
    background: color-mix(in srgb, var(--theme-primary-500) 8%, var(--ui-surface));
}
.pk-line-name { font-size: 14px; font-weight: 600; color: var(--ui-heading); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pk-line-sub { font-size: 12.5px; color: var(--ui-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pk-line-addons { font-size: 11px; color: var(--ui-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pk-line .pk-step { height: 32px; border-color: var(--ui-border-strong); background: var(--ui-surface); }
.pk-line .pk-step button { color: var(--ui-heading); }
.pk-line-total { font-size: 14px; font-weight: 700; color: var(--ui-heading); white-space: nowrap; min-width: 66px; text-align: end; }
.pk-x { width: 22px; height: 22px; padding: 0; border: 0; border-radius: 6px; background: transparent; color: var(--ui-text-muted); font-size: 18px; line-height: 1; }
.pk-x:hover { color: var(--theme-error-500); background: var(--ui-surface-muted); }
.pk-totals { display: flex; flex-direction: column; gap: 7px; padding: 14px; border-top: 1px solid var(--ui-border); background: var(--ui-surface); }
.pk-row { display: flex; justify-content: space-between; font-size: 14px; color: var(--ui-text-muted); }
.pk-row span:last-child { color: var(--ui-text); }
.pk-row-note, .pk-row-note span:last-child { font-size: 12.5px; color: var(--ui-text-muted) !important; }
.pk-minus span:first-child { color: var(--theme-primary-600); }
.pk-minus span:last-child { color: var(--theme-primary-600); }
.pk-grand { margin-top: 6px; padding-top: 12px; border-top: 1px dashed var(--ui-border-strong); color: var(--ui-heading); align-items: baseline; }
.pk-grand span { font-size: 17px; font-weight: 600; color: var(--ui-heading) !important; }
.pk-grand strong { font-size: 28px; font-weight: 700; color: var(--ui-heading); }
.pk-pay-methods { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-top: 2px; }
.pk-pay-methods button {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 36px; padding: 0 8px; border-radius: 9px; white-space: nowrap; min-width: 0;
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text); font-size: 13px; font-weight: 600;
}
.pk-pay-methods button.active { border-color: var(--theme-primary-500); background: var(--ui-primary-soft); color: var(--theme-primary-600); }
.pk-company { display: flex; flex-direction: column; gap: 8px; padding: 8px 10px; border: 1px solid var(--ui-border-strong); border-radius: 9px; background: var(--ui-surface); color: var(--ui-text); font-size: 13px; font-weight: 600; }
.pk-company-fields { display: grid; grid-template-columns: 1fr; gap: 6px; }
.pk-totals .pos-cash { padding: 10px; }
.pk-cash-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: 13px; font-weight: 600; }
.pk-cash-input { max-width: 170px; }
.pk-totals .pos-cash-quick { margin-top: 6px; }
.pk-totals .pos-cash-change { margin-top: 8px; padding: 6px 10px; }
.pk-totals .pos-cash-change strong { font-size: 16px; }
.pk-totals-compact { gap: 10px; }
.pk-totals-compact .pk-paynow { flex: none; width: 100%; }
.pk-totals-compact .pk-grand { margin-top: 0; padding-top: 0; border-top: 0; }
.pk-pay-dialog { padding: 0; border: 0; }
.pk-pay-notice {
    display: flex; gap: 10px; padding: 10px 12px; margin-bottom: 4px; border-radius: 10px; font-size: 13px; color: var(--ui-text);
    background: color-mix(in srgb, var(--theme-warn-500) 14%, var(--ui-surface));
    border: 1px solid color-mix(in srgb, var(--theme-warn-500) 50%, var(--ui-border));
}
.pk-pay-notice i { flex: none; font-size: 18px; line-height: 1.2; color: var(--theme-warn-500); }
.pk-pay-notice div { display: flex; flex-direction: column; gap: 2px; }
.pk-pay-notice strong { color: var(--ui-heading); }
.pk-pay-dialog .pk-grand strong { font-size: 24px; }
.pk-paynow {
    flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 10px; height: 54px; border: 0; border-radius: 12px;
    background: var(--theme-primary-600, var(--theme-primary-500)); color: #fff; font-size: 17px; font-weight: 700;
}
.pk-paynow:hover:not(:disabled) { background: var(--theme-primary-700, var(--theme-primary-600)); }
.pk-paynow:disabled { opacity: .5; }
.pk-paynow .pos-kbd { background: rgba(255, 255, 255, .18); border-color: rgba(255, 255, 255, .45); color: #fff; }

/* ---------- Footer bar ---------- */
.pk-bottom {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin: 0 -14px; padding: 10px 14px;
    background: var(--ui-surface); border-top: 1px solid var(--ui-border-strong);
}
.pk-bills, .pk-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.pk-bill-tab {
    display: inline-flex; align-items: center; height: 40px; overflow: hidden; border-radius: 10px;
    border: 1px solid var(--ui-border-strong); background: var(--ui-surface-muted); color: var(--ui-heading); font-size: 14px; font-weight: 600;
}
.pk-bill-tab.active { background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; }
.pk-bill-open, .pk-bill-close { height: 100%; border: 0; background: transparent; color: inherit; font: inherit; }
.pk-bill-open { display: inline-flex; align-items: center; gap: 6px; padding: 0 12px; }
.pk-bill-close { width: 28px; margin-inline-start: -8px; padding: 0; opacity: .7; font-size: 17px; line-height: 1; }
.pk-bill-close:hover { opacity: 1; }
.pk-bill-open:focus-visible, .pk-bill-close:focus-visible { outline: 2px solid currentColor; outline-offset: -4px; border-radius: 8px; }
.pk-actions .pk-danger { border-color: color-mix(in srgb, var(--theme-error-500) 35%, var(--ui-border-strong)); }
.pk-status { margin-inline-start: auto; display: flex; align-items: center; gap: 10px; font-size: 14px; }
.pk-online { display: inline-flex; align-items: center; gap: 6px; color: var(--theme-success-500); font-weight: 600; }
.pk-online.off { color: var(--theme-error-500); }
.pk-online.off .pk-dot { background: var(--theme-error-500); }
.pk-opened { color: var(--ui-text-muted); margin-inline-end: 6px; }
.pk-key { border-color: var(--theme-primary-500); background: var(--ui-primary-soft); color: var(--theme-primary-600); }

/* ---------- Responsive ----------
   >= 1400 desktop: products | cart 440px.   1200-1399 laptop: cart 380px.
   768-1199 tablet / small laptop: still products | cart (cart 340px, 320px below 992), full-height panes.
   <= 767 phone: one column, the cart under the products, Place order in a sticky bar (.pk-mbar). */
.pk-mbar { display: none; }
.pk-top, .pk-products, .pk-cart { min-width: 0; }

@media (max-width: 1399.98px) {
    .pk-main, .pk-layout-wide .pk-main { grid-template-columns: minmax(0, 1fr) 380px; }
    .pk-layout-left .pk-main { grid-template-columns: 380px minmax(0, 1fr); }
}
@media (max-width: 1199.98px) {
    .pk-main, .pk-layout-wide .pk-main { grid-template-columns: minmax(0, 1fr) 340px; }
    .pk-layout-left .pk-main { grid-template-columns: 340px minmax(0, 1fr); }
    .pk-hide-sm { display: none; }
    .pk-status .pk-seg { display: none; } /* the layout switch (cart left / right / wide) needs the wide screen */
}
@media (max-width: 991.98px) {
    .pk-main, .pk-layout-wide .pk-main { grid-template-columns: minmax(0, 1fr) 320px; }
    .pk-layout-left .pk-main { grid-template-columns: 320px minmax(0, 1fr); }
    .pk .pos-kbd { display: none; } /* shortcut hints are for a keyboard */
    .pk .pos-shortcut-keys .pos-kbd { display: inline-block; } /* ...but the shortcuts list itself shows the keys */
    .pk-cart-head .pk-link[aria-label] { display: none; }
    .pk-cart-head { flex-wrap: wrap; }
    .pk-scan { flex-basis: 240px; }
    .pk-grand strong { font-size: 24px; }
}
@media (max-width: 767.98px) {
    .pk { height: auto; min-height: 0; }
    .pk-body { padding: 10px 12px 0; gap: 10px; }
    .pk-main, .pk-layout-left .pk-main, .pk-layout-wide .pk-main { grid-template-columns: minmax(0, 1fr); }
    .pk-layout-left .pk-cart { order: 0; }
    .pk-grid-wrap, .pk-lines { overflow: visible; }
    .pk-bottom { margin: 0 -12px; padding: 8px 12px; }

    /* Header: menu + tools on the first row, scan box full width under it, customer / register buttons below */
    .pk-top { gap: 8px; }
    .pk-top > .pk-icon:first-child { order: 1; }
    .pk-top-end { order: 2; margin-inline-start: auto; gap: 6px; position: relative; }
    .pk-top-end > .pk-drop { position: static; } /* header menus open from the row's end, so none leaves the screen */
    .pk-top-end > .pk-btn:first-child { display: none; } /* full screen: not useful on a phone */
    .pk-scan { order: 3; flex: 1 1 100%; }
    .pk-customer { order: 4; flex: 1 1 140px; }
    .pk-customer > .pk-btn { width: 100%; }
    .pk-customer .pk-ellipsis { flex: 1; text-align: start; max-width: none; }
    .pk-top > .pk-btn { order: 5; }
    .pk-menu { width: min(300px, calc(100vw - 24px)); }
    .pk-menu-end { width: min(240px, calc(100vw - 24px)); }
    .pk-sound-menu { width: 170px; }

    /* Product filters: stock tabs scroll sideways instead of being cut off, sort box takes the free width */
    .pk-filters { flex-wrap: wrap; }
    .pk-filters > .pk-seg { max-width: 100%; overflow-x: auto; scrollbar-width: none; }
    .pk-filters > .pk-seg::-webkit-scrollbar { display: none; }
    .pk-filters > .pk-seg button { flex: none; white-space: nowrap; }
    .pk-filters-end { flex: 1 1 100%; }
    .pk-sort { min-width: 0; flex: 1; }

    .pk-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .pk-card-img { height: 96px; }
    .pk-card-img img { max-height: 80px; }
    .pk-card-body { min-height: 0; padding: 8px 9px 9px; }
    .pk-card-foot { flex-wrap: wrap; }
    .pk-price strong { font-size: 16px; }
    .pk-pager { justify-content: center; }

    .pk-cart-head { padding: 12px; }
    .pk-line { grid-template-columns: 34px minmax(0, 1fr) auto 22px; padding: 9px 12px; }
    .pk-line-total { display: none; }
    .pk-status { margin-inline-start: 0; flex: 1 1 100%; justify-content: space-between; }
    .pk-opened { display: none; }

    /* Sticky checkout bar */
    .pk-mbar {
        display: flex; align-items: center; gap: 10px; position: sticky; bottom: 0; z-index: 20; margin: 0 -12px;
        padding: 8px 12px calc(8px + env(safe-area-inset-bottom, 0px));
        background: var(--ui-surface); border-top: 1px solid var(--ui-border-strong);
    }
    .pk-mbar-cart {
        flex: 0 1 auto; display: inline-flex; align-items: center; gap: 8px; height: 46px; padding: 0 12px;
        border: 1px solid var(--ui-border-strong); border-radius: 10px; background: var(--ui-surface); color: var(--ui-heading);
    }
    .pk-mbar-total { font-size: 17px; font-weight: 700; white-space: nowrap; }
    .pk-mbar .pk-paynow { height: 46px; font-size: 15px; min-width: 0; padding: 0 12px; }
}
@media (max-width: 575.98px) {
    .pk-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 359.98px) {
    .pk-grid { grid-template-columns: minmax(0, 1fr); }
    .pk-mbar-cart i { display: none; }
}
@media (prefers-reduced-motion: reduce) {
    .pk-card, .pk-card:active { transition: none; transform: none; }
}

/* ---------- Icon alignment: Bootstrap Icons sit 0.125em low; inside centred boxes they must not ---------- */
.pk-btn i, .pk-icon i, .pk-plus i, .pk-seg button i, .pk-x i, .pk-link i, .pk-info i, .pk-chip i, .pk-paynow i, .pk-scan-icon {
    display: inline-flex; align-items: center; justify-content: center; line-height: 1;
}
.pk-btn i::before, .pk-plus i::before, .pk-seg button i::before, .pk-x i::before, .pk-link i::before, .pk-info i::before,
.pk-chip i::before, .pk-paynow i::before, .pk-scan-icon::before, .pk-options i::before { vertical-align: 0 !important; }
.pk-plus { line-height: 1; padding: 0; }
.pk-plus i { width: 100%; height: 100%; font-size: 22px; }
.pk-seg-icons button { display: inline-flex; align-items: center; justify-content: center; }
.pk-seg-icons button i { font-size: 16px; }
.pk-x { display: inline-flex; align-items: center; justify-content: center; }
.pk-info { line-height: 1; }

/* Product dialog: sizes as tiles */

/* Size drop-down on a cart line: its own arrow, text never under it (beats the global select styles) */

.pk-open-info {
    display: flex; gap: 10px; padding: 12px 14px; border-radius: 12px; font-size: 13px;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border); color: var(--ui-text-muted);
}
.pk-open-info i { font-size: 18px; flex: none; }
.pk-cash-big { font-size: 22px !important; font-weight: 700; }
</style>
