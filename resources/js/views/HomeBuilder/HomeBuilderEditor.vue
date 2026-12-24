<template>
    <div class="hb-editor">
        <!-- ===== Top bar ===== -->
        <div class="hb-topbar">
            <div class="hb-tb-left">
                <router-link to="/home_builder" class="hb-tb-back" :title="__('back')">
                    <ArrowLeft :size="16" />
                </router-link>
                <input type="text" class="form-control form-control-sm hb-name-input" v-model="name"
                    :placeholder="__('enter_name')">
                <span class="hb-tb-status" :class="status === 'published' ? 'is-live' : 'is-draft'">
                    <i></i>{{ status === 'published' ? __('published') : __('draft') }}
                </span>
                <span class="hb-meta-chip hb-meta-wide">
                    {{ moduleName }} · {{ homeType === 'category' ? __('category_wise_home') : __('module_based_home') }}
                </span>
                <span v-if="layout && layout.is_default" class="hb-meta-chip is-default d-none d-xl-inline-flex">{{ __('default') }}</span>
            </div>
            <div class="hb-tb-right">
                <div class="hb-tb-seg" role="group">
                    <button type="button" :class="{ 'is-on': previewSource === 'draft' }"
                        @click="setSource('draft')">{{ __('edit_draft') }}</button>
                    <button type="button" :class="{ 'is-on': previewSource === 'published' }"
                        @click="setSource('published')">{{ __('edit_published') }}</button>
                </div>
                <span class="hb-tb-divider"></span>
                <button class="hb-tb-btn is-icon" @click="openSetupWizard"
                    :disabled="saving || publishing" v-if="$can('home_builder_update')"
                    v-b-tooltip.hover :title="__('edit_setup')" :aria-label="__('edit_setup')">
                    <Settings :size="16" />
                </button>
                <!-- Draft mode: save the draft + schedule its auto-publish. -->
                <button v-if="previewSource === 'draft'" class="hb-tb-btn"
                    @click="saveDraft" :disabled="saving || publishing">
                    <b-spinner small v-if="saving"></b-spinner>
                    <Save :size="15" v-else />
                    {{ __('save_draft') }}
                </button>

                <button class="hb-tb-btn" @click="liveScheduleOpen = true"
                    :disabled="saving || publishing" v-if="$can('home_builder_publish')"
                    v-b-tooltip.hover :title="__('home_page_schedule')">
                    <CalendarRange :size="15" /> {{ __('live_schedule') }}
                </button>
                <!-- Draft mode: auto-publish the draft at a set time. -->
                <button v-if="previewSource === 'draft'" class="hb-tb-btn is-icon" :class="{ 'is-active': scheduledPublishAt }"
                    @click="openSchedule" :disabled="saving || publishing" v-show="$can('home_builder_publish')"
                    v-b-tooltip.hover :title="scheduledPublishAt ? __('scheduled') : __('schedule_publish')" :aria-label="__('schedule_publish')">
                    <CalendarClock :size="16" />
                </button>
                <!-- Publish: draft mode promotes the draft; published mode pushes the live edits. -->
                <button class="hb-tb-btn is-primary" @click="publish" :disabled="saving || publishing"
                    v-if="$can('home_builder_publish')">
                    <b-spinner small v-if="publishing"></b-spinner>
                    <Rocket :size="15" v-else />
                    {{ previewSource === 'published' ? __('publish_changes') : __('publish') }}
                </button>
            </div>
        </div>

        <!-- Pending-schedule banner: draft will auto-publish at the shown local time. -->
        <div v-if="scheduledPublishAt" class="alert alert-info d-flex align-items-center gap-2 py-2 px-3 mb-2 small">
            <CalendarClock :size="16" />
            <span>{{ __('draft_will_publish_at') }} <strong>{{ scheduledLocalDisplay }}</strong></span>
            <button class="btn btn-sm btn-link text-danger p-0 ms-auto" @click="cancelSchedule"
                :disabled="scheduling">{{ __('cancel_schedule') }}</button>
        </div>

        <!-- Schedule modal -->
        <b-modal v-model="showScheduleModal" :title="__('schedule_publish')" centered
            :ok-title="__('save')" :cancel-title="__('cancel')" :ok-disabled="scheduling || !scheduleInput"
            @ok.prevent="saveSchedule">
            <p class="text-muted small mb-2">{{ __('schedule_publish_note') }}</p>
            <div class="form-group">
                <label class="small" for="hb_schedule_at">{{ __('publish_date_and_time') }}</label>
                <AppDatePicker time id="hb_schedule_at" :min="nowLocal" v-model="scheduleInput" />
            </div>
            <div class="alert alert-warning small mt-3 mb-0">
                {{ __('schedule_publish_warning') }}
            </div>
        </b-modal>

        <LiveScheduleModal v-model="liveScheduleOpen" :layout="layout" @saved="onLiveScheduleSaved" />

        <!-- Category bar (category wise): full-width tab list + add/reorder actions. -->
        <div v-if="!loading && homeType === 'category'" class="hb-cat-bar">
            <div class="hb-cat-bar-pills">
                <button v-for="t in categoryTabs" :key="t.key" type="button" class="hb-cat-pill"
                    :class="{ active: t.key === activeTabKey, inactive: t.active === false }"
                    @click="switchTab(t.key)"
                    v-b-tooltip.hover :title="t.active === false ? __('inactive') : ''">
                    {{ tabLabel(t.key) }}
                    <span v-if="t.kind === 'custom'" class="hb-cat-pill-badge">{{ __('custom') }}</span>
                </button>
            </div>
            <div class="hb-cat-bar-actions ms-auto">
                <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="!activeTabKey"
                    v-b-tooltip.hover :title="__('clone_category_from_layout_hint')" @click="openImport">
                    <Copy :size="14" /> {{ __('clone_category_from_layout') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="openReorder">
                    <ArrowUpDown :size="14" /> {{ __('custom_categories') }}
                </button>
                <button type="button" class="btn btn-sm btn-primary" @click="addCategoryOpen = true">
                    <Plus :size="14" /> {{ __('add_category') }}
                </button>
            </div>
        </div>

        <!-- Loading: skeleton matching the 3-column builder (section list |
             preview | config) so the layout doesn't jump when the editor mounts. -->
        <div v-if="loading" class="hb-grid hb-skel">
            <!-- Col 1: section list -->
            <div class="hb-col hb-col-list">
                <div class="skel skel-line" style="width:55%;height:.9rem;margin-bottom:1rem"></div>
                <div v-for="n in 6" :key="'hbskl-' + n" class="hb-skel-row">
                    <div class="skel hb-skel-grip"></div>
                    <div class="skel skel-line mb-0" style="flex:1"></div>
                    <div class="skel hb-skel-dot"></div>
                </div>
                <div class="skel hb-skel-add"></div>
            </div>
            <!-- Col 2: preview -->
            <div class="hb-col hb-col-preview">
                <div class="skel hb-skel-preview"></div>
            </div>
            <!-- Col 3: config panel -->
            <div class="hb-col hb-col-config">
                <div class="hb-skel-config">
                    <div class="skel skel-line" style="width:50%;height:.95rem;margin-bottom:1.1rem"></div>
                    <div v-for="n in 5" :key="'hbskc-' + n" class="hb-skel-field">
                        <div class="skel skel-line" style="width:35%;margin-bottom:.5rem"></div>
                        <div class="skel hb-skel-input"></div>
                    </div>
                </div>
            </div>
        </div>

        <div v-else class="hb-grid" :class="'is-dev-' + previewPlatform">
            <!-- ===== Col 1: sections + header config ===== -->
            <div class="hb-col hb-col-list">
                <!-- Note + category rail stay stuck under the top bar while the
                     builder list scrolls. -->
                <div class="hb-subhead">
                    <div class="alert py-2 px-3 mb-2 small d-flex align-items-center gap-2"
                        :class="previewSource === 'published' ? 'alert-info' : 'alert-secondary'">
                        <component :is="previewSource === 'published' ? 'Rocket' : 'Pen'" :size="14" />
                        {{ previewSource === 'published' ? __('editing_published_layout') : __('editing_draft_layout') }}
                    </div>
                </div>
                <div>
                <!-- Header Settings — selectable; its config opens in the right panel. -->
                <div class="hb-sec-row hb-header-row" :class="{ active: selectedIsHeader }" @click="selectHeader">
                    <span class="hb-sec-row-icon"><Settings :size="15" /></span>
                    <span class="hb-sec-row-title">{{ __('header_settings') }}</span>
                </div>
                <!-- /hb-header-card -->

                <!-- Sections heading + inline add -->
                <div class="d-flex align-items-center justify-content-between my-2">
                    <h6 class="mb-0 fw-bold">{{ __('sections') }}</h6>
                    <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                        @click="addSectionOpen = true">
                        <Plus :size="15" /> {{ __('add') }}
                    </button>
                </div>

                <!-- Section list — ONLY these reorder (drag handle). Click selects → Col 3. -->
                <div class="hb-sections">
                    <draggable v-model="activeConfig.sections" item-key="id" handle=".hb-row-grip"
                        :animation="180" ghost-class="hb-drag-ghost"
                        @start="dragging = true" @end="dragging = false">
                        <template #item="{ element: section, index }">
                            <div class="hb-sec-row" :class="{ active: section.id === selectedSectionId, inactive: !section.active }"
                                @click="selectSection(section.id)">
                                <span class="hb-row-grip" :title="__('drag_to_reorder')"><GripVertical :size="15" /></span>
                                <span class="hb-sec-row-icon"><component :is="iconFor(section.type)" :size="15" /></span>
                                <span class="hb-sec-row-title">{{ __(section.type) }} <small class="text-muted">#{{ index + 1 }}</small></span>
                                <div class="form-check form-switch m-0 ms-auto" @click.stop
                                    v-b-tooltip.hover :title="section.active ? __('active') : __('inactive')">
                                    <input type="checkbox" class="form-check-input" v-model="section.active">
                                </div>
                                <div class="dropdown hb-row-menu" @click.stop>
                                    <button type="button" class="btn btn-xs p-1 text-muted" data-bs-toggle="dropdown"
                                        data-bs-container="body" aria-expanded="false" :title="__('actions')">
                                        <MoreVertical :size="15" />
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item d-flex align-items-center gap-2" href="#"
                                            @click.prevent="cloneSection(index)"><Copy :size="14" /> {{ __('clone') }}</a></li>
                                        <li><a class="dropdown-item d-flex align-items-center gap-2 text-danger" href="#"
                                            @click.prevent="removeSection(index)"><Trash2 :size="14" /> {{ __('delete') }}</a></li>
                                    </ul>
                                </div>
                            </div>
                        </template>
                    </draggable>

                    <p v-if="!activeConfig.sections.length" class="text-muted text-center py-3">
                        {{ __('no_sections_yet') }}
                    </p>
                </div>
                </div><!-- /hb-readonly -->
            </div>

            <!-- ===== Col 2: live preview (hugs the device — no empty space beside) ===== -->
            <div class="hb-col hb-col-preview">
                <div class="hb-preview-sticky">
                    <LivePreview :config="previewConfig" :languages="languages" :active-lang="activeLang"
                        :default-lang="defaultLang" :all-products="pickerProducts" :all-categories="pickerCategories"
                        :all-brands="allBrands" :all-sellers="allSellers" :all-countries="allCountries"
                        :platform="previewPlatform" @update:platform="previewPlatform = $event"
                        :category-tabs="previewTabs" :active-category-id="activeTabKey"
                        :home-type="homeType" :module-name="moduleName"
                        :modules="previewModules" :active-module-id="activeModuleId"
                        :selected-section-id="selectedSectionId"
                        @tab-click="onPreviewTabClick" @edit-section="selectSection" />
                </div>
            </div>

            <!-- ===== Col 3: config panel (header settings OR selected section) ===== -->
            <div class="hb-col hb-col-config">
                <div class="hb-config-panel">
                    <!-- Header settings config -->
                    <template v-if="selectedIsHeader">
                        <div class="hb-config-head">
                            <Settings :size="16" />
                            <strong class="text-truncate">{{ __('header_settings') }}</strong>
                        </div>
                                        <!-- copy layout from another category tab -->
                <div v-if="homeType === 'category' && copyFromOptions.length" class="hb-copy-bar mb-2">
                    <label class="small text-muted me-1">{{ __('copy_layout_from') }}:</label>
                    <AppSelect v-model="copySource" class="hb-copy-select" size="sm"
                        :options="copyFromOptions" label-key="label" track-by="key"
                        :placeholder="__('select_category_to_copy')" />
                    <button type="button" class="btn btn-sm btn-outline-primary"
                        v-b-tooltip.hover :title="__('apply_copy_hint')"
                        :disabled="!copySource" @click="applyCopy">
                        <Copy :size="15" /> {{ __('apply_copy') }}
                    </button>
                </div>

                <!-- One-click seasonal themes: header colours, effect and button animation together. -->
                <HbGroup :title="__('seasonal_themes', 'Seasonal themes')">
                    <SeasonalThemes :cfg="activeConfig" :can-apply-all="homeType === 'category' && tabKeys.length > 1" @apply-all="applyThemeAll" />
                </HbGroup>

                <!-- header background: whole home page (module) or the active tab (category wise) -->
                <HbGroup :title="homeType === 'category' ? __('header_background_for') + ' ' + tabLabel(activeTabKey) : __('header_background')"
                    :hint="__('header_background_hint')">
                    <!-- One choice for the background: solid colour, gradient or image. -->
                    <ChoiceChips :model-value="headerBgMode" @update:model-value="setHeaderBgMode"
                        :options="[{ value: 'solid', label: __('solid_color', 'Solid color') }, { value: 'gradient', label: __('gradient', 'Gradient') }, { value: 'image', label: __('image') }]" />
                    <div v-if="headerBgMode === 'image'" class="hb-hdr-uploads mt-2">
                        <HbImageUpload :label="__('app')" :model-value="activeConfig.background_image_url.app"
                            @update:model-value="activeConfig.background_image_url.app = $event" />
                        <HbImageUpload :label="__('tablet')" :model-value="activeConfig.background_image_url.tablet"
                            @update:model-value="activeConfig.background_image_url.tablet = $event" />
                        <HbImageUpload :label="__('web')" :model-value="activeConfig.background_image_url.web"
                            @update:model-value="activeConfig.background_image_url.web = $event" />
                    </div>
                    <!-- Gradient: Light / Dark tabs, then the editor (type, angle, stops). -->
                    <div v-if="headerBgMode === 'gradient'" class="hb-hdr-grad mt-2">
                        <GradientEditor v-if="gradientTheme === 'light' || activeConfig.background_gradient_dark"
                            :model-value="gradientTheme === 'light' ? activeConfig.background_gradient : activeConfig.background_gradient_dark"
                            @update:model-value="activeConfig[gradientTheme === 'light' ? 'background_gradient' : 'background_gradient_dark'] = $event">
                            <template #lead><span class="hb-hdr-grad-tabs" role="tablist">
                                <button v-for="t in ['light', 'dark']" :key="t" type="button" role="tab" :aria-selected="gradientTheme === t"
                                    :class="{ 'is-on': gradientTheme === t }" v-b-tooltip.hover
                                    :title="t === 'light' ? __('light_theme', 'Light theme') : __('dark_theme', 'Dark theme')" @click="gradientTheme = t">
                                    <component :is="t === 'light' ? 'Sun' : 'Moon'" :size="14" />
                                </button>
                            </span></template>
                            <template v-if="gradientTheme === 'dark'" #trail>
                                <div class="form-check form-switch hb-hdr-grad-same">
                                    <input :id="'hb-grad-same-' + activeTabKey" type="checkbox" class="form-check-input"
                                        :checked="!activeConfig.background_gradient_dark" @change="toggleDarkGradient($event.target.checked)">
                                    <label class="form-check-label" :for="'hb-grad-same-' + activeTabKey">{{ __('same_as_light', 'Same as light') }}</label>
                                </div>
                            </template>
                        </GradientEditor>
                        <!-- Dark theme following the light gradient: tabs, switch and one line of help. -->
                        <div v-else class="hb-hdr-grad-top">
                            <span class="hb-hdr-grad-tabs" role="tablist">
                                <button v-for="t in ['light', 'dark']" :key="t" type="button" role="tab" :aria-selected="gradientTheme === t"
                                    :class="{ 'is-on': gradientTheme === t }" v-b-tooltip.hover
                                    :title="t === 'light' ? __('light_theme', 'Light theme') : __('dark_theme', 'Dark theme')" @click="gradientTheme = t">
                                    <component :is="t === 'light' ? 'Sun' : 'Moon'" :size="14" />
                                </button>
                            </span>
                            <span class="hb-hdr-grad-note">{{ __('dark_uses_light_gradient', 'Dark theme uses the light gradient. Turn off "Same as light" to set its own.') }}</span>
                            <div class="form-check form-switch hb-hdr-grad-same">
                                <input :id="'hb-grad-same-' + activeTabKey" type="checkbox" class="form-check-input"
                                    :checked="!activeConfig.background_gradient_dark" @change="toggleDarkGradient($event.target.checked)">
                                <label class="form-check-label" :for="'hb-grad-same-' + activeTabKey">{{ __('same_as_light', 'Same as light') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="hb-hdr-colors mt-2">
                        <div v-if="headerBgMode === 'solid'">
                            <label class="hb-hdr-lbl">{{ __('background_color') }}</label>
                            <ColorInput show-hex placeholder="#FFE94B"
                                :model-value="activeConfig.background_color" @update:model-value="activeConfig.background_color = $event" />
                            <label class="hb-hdr-lbl mt-1">{{ __('dark_theme') }}</label>
                            <ColorInput show-hex placeholder="#000000"
                                :model-value="activeConfig.background_color_dark" @update:model-value="activeConfig.background_color_dark = $event" />
                        </div>
                        <div>
                            <label class="hb-hdr-lbl">
                                {{ __('text_color') }}
                                <Info :size="13" class="hb-hdr-info" v-b-tooltip.hover :title="__('header_text_color_hint')" />
                            </label>
                            <ColorInput show-hex placeholder="#000000"
                                :model-value="activeConfig.text_color" @update:model-value="activeConfig.text_color = $event" />
                            <label class="hb-hdr-lbl mt-1">{{ __('dark_theme') }}</label>
                            <ColorInput show-hex placeholder="#FFFFFF"
                                :model-value="activeConfig.text_color_dark" @update:model-value="activeConfig.text_color_dark = $event" />
                        </div>
                    </div>
                </HbGroup>

                <HbGroup :title="__('effect') === 'effect' ? 'Effect' : __('effect')">
                    <EffectFields header :cfg="activeConfig" />
                    <label class="hb-hdr-lbl mt-2">{{ __('button_animation', 'Button animation') }}</label>
                    <ChoiceChips :model-value="activeConfig.cta_animation || 'none'" @update:model-value="activeConfig.cta_animation = $event"
                        :options="[{ value: 'none', label: __('none', 'None') }, { value: 'pulse', label: __('pulse', 'Pulse') }, { value: 'bounce', label: __('bounce', 'Bounce') }, { value: 'shake', label: __('shake', 'Shake') }, { value: 'wiggle', label: __('wiggle', 'Wiggle') }, { value: 'heartbeat', label: __('heartbeat', 'Heartbeat') }, { value: 'glow', label: __('glow', 'Glow') }, { value: 'float', label: __('float', 'Float') }]" />
                    <small class="text-muted">{{ __('button_animation_hint', 'A gentle pulse, bounce, shake, wiggle, heartbeat, glow or float on the Shop now and cart buttons. The app and website draw it.') }}</small>
                </HbGroup>

                <!-- Module buttons in the header (Ecommerce, Grocery, ...). Off = system theme colours; on = every
                     colour required, light theme on the left, dark theme on the right (or "same as light"). -->
                <div ref="moduleButtonsGroup">
                <HbGroup :title="__('module_buttons', 'Module buttons')"
                    :hint="__('module_buttons_hint', 'Colours of the module buttons in the header: background, icon and text of the selected button and of the other buttons.')">
                    <div class="form-check form-switch hb-modbtn-switch">
                        <input :id="'hb-mod-on-' + activeTabKey" type="checkbox" class="form-check-input"
                            :checked="!!activeConfig.module_colors_enabled" @change="toggleModuleColors($event.target.checked)">
                        <label class="form-check-label" :for="'hb-mod-on-' + activeTabKey">
                            {{ __('custom_module_button_colors', 'Custom module button colours') }}
                        </label>
                    </div>
                    <p v-if="!activeConfig.module_colors_enabled" class="hb-modbtn-note">
                        <Info :size="13" class="hb-modbtn-note-ico" />
                        <span>{{ __('module_buttons_system_note', 'Off: the module buttons use the system theme colours (light and dark).') }}</span>
                    </p>
                    <template v-else>
                        <p class="hb-modbtn-note">
                            <Info :size="13" class="hb-modbtn-note-ico" />
                            <span>{{ __('module_buttons_on_hint', 'Set every colour for the light theme, and for the dark theme unless it is the same as light.') }}</span>
                        </p>
                        <div class="hb-modbtn-cols">
                            <section v-for="col in moduleThemeColumns" :key="col.suffix || 'light'" class="hb-modbtn-col"
                                :class="'is-' + (col.suffix ? 'dark' : 'light')">
                                <header class="hb-modbtn-col-head">
                                    <component :is="col.suffix ? 'Moon' : 'Sun'" :size="14" class="hb-modbtn-col-ico" />
                                    <span>{{ col.label }}</span>
                                </header>
                                <div v-if="col.suffix" class="form-check form-switch hb-modbtn-same">
                                    <input :id="'hb-mod-same-' + activeTabKey" type="checkbox" class="form-check-input"
                                        :checked="!!activeConfig.module_colors_dark_same" @change="toggleModuleDarkSame($event.target.checked)">
                                    <label class="form-check-label" :for="'hb-mod-same-' + activeTabKey">
                                        {{ __('dark_theme_same_as_light', 'Dark theme: same as light') }}
                                    </label>
                                </div>
                                <p v-if="col.suffix && activeConfig.module_colors_dark_same" class="hb-modbtn-note mb-0">
                                    {{ __('dark_uses_light_module_colors', 'The dark theme uses the light theme colours. Turn off "Dark theme: same as light" to set its own.') }}
                                </p>
                                <template v-else>
                                    <div v-for="grp in moduleButtonGroups" :key="grp.key" class="hb-modbtn-grp">
                                        <span class="hb-modbtn-grp-t">{{ grp.label }}</span>
                                        <div v-for="row in grp.rows" :key="row.key" class="hb-modbtn-item"
                                            :class="{ 'has-error': moduleColorError(row.key + col.suffix) }">
                                            <span class="hb-modbtn-l">{{ row.label }} <span class="hb-modbtn-req" aria-hidden="true">*</span></span>
                                            <ColorInput show-hex clearable placeholder="#RRGGBB"
                                                :model-value="activeConfig[row.key + col.suffix]"
                                                @update:model-value="activeConfig[row.key + col.suffix] = $event" />
                                            <small v-if="moduleColorError(row.key + col.suffix)" class="hb-modbtn-err">
                                                {{ moduleColorError(row.key + col.suffix) }}
                                            </small>
                                        </div>
                                    </div>
                                </template>
                            </section>
                        </div>
                    </template>
                </HbGroup>
                </div>

                <HbGroup v-if="homeType === 'category'" :title="__('category_icon')" :hint="__('category_icon_hint')">
                    <div class="hb-hdr-icon">
                        <HbImageUpload v-model="activeConfig.header_icon_url" />
                    </div>
                </HbGroup>

                <!-- search-bar hints: one list per layout (single) or per tab (category_wise) -->
                <HbGroup :title="__('search_suggestions')" :count="(activeConfig.search_suggestions || []).length"
                    :hint="__('search_suggestions_hint')" class="mb-0">
                    <AppSelect size="sm" multiple taggable tags-only :options="[]"
                        :model-value="activeConfig.search_suggestions"
                        @update:model-value="activeConfig.search_suggestions = $event"
                        :placeholder="__('type_a_name_and_press_enter')" />
                    <small class="hb-hdr-note">{{ __('search_suggestions_empty_note') }}</small>
                </HbGroup>

                    </template>
                    <!-- Selected section config (status toggle + delete live in the section list). -->
                    <template v-else-if="selectedSection">
                        <div class="hb-config-head">
                            <span class="hb-sec-row-icon"><component :is="iconFor(selectedSection.type)" :size="16" /></span>
                            <strong class="text-truncate">{{ __(selectedSection.type) }}</strong>
                            <div class="hb-plat-toggles ms-auto" v-b-tooltip.hover :title="__('show_on_platforms')">
                                <button v-for="p in platformOptions" :key="p.value" type="button"
                                    class="hb-plat-btn" :class="{ on: platformOn(selectedSection, p.value) }"
                                    :disabled="platformOn(selectedSection, p.value) && onlyPlatformLeft(selectedSection)"
                                    @click="togglePlatform(selectedSection, p.value)">
                                    {{ p.text }}
                                </button>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                @click="onSaveTemplate(selectedSection)" v-b-tooltip.hover :title="__('save_as_template')">
                                <Bookmark :size="14" />
                            </button>
                        </div>
                        <SectionEditor panel :section="selectedSection" :index="selectedSectionIndex"
                            :languages="languages" :default-lang="defaultLang" :all-products="pickerProducts"
                            :all-categories="allCategories" :scoped-categories="pickerCategories" :all-brands="allBrands"
                            :all-pages="allPages" :all-sellers="allSellers" @save-template="onSaveTemplate" />
                    </template>
                    <div v-else class="hb-config-empty text-muted text-center">
                        <MousePointerClick :size="30" class="mb-2 opacity-50" />
                        <div>{{ __('select_a_section_to_edit') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Add Section modal: section types + templates -->
        <b-modal v-model="addSectionOpen" :title="__('add_section')" no-footer centered size="lg">
            <p class="text-muted small mb-2">{{ __('add_section_hint') }}</p>
            <div class="row g-2">
                <div class="col-6 col-md-4" v-for="t in sectionTypes" :key="t.value">
                    <SectionTypeCard :type="t.value" :icon="t.icon" @pick="addSection" />
                </div>
            </div>
            <hr>
            <button type="button" class="btn btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-1"
                @click="addSectionOpen = false; templatePickerOpen = true">
                <Sparkles :size="15" /> {{ __('use_template') }}
            </button>
        </b-modal>

        <!-- Custom categories modal (order, rename, enable, delete): applies only on OK. -->
        <b-modal v-model="reorderOpen" :title="__('custom_categories')" centered
            :ok-title="__('apply')" :cancel-title="__('cancel')" @ok.prevent="applyReorder">
            <p class="text-muted small mb-2">{{ __('drag_to_reorder') }}</p>
            <draggable v-model="reorderTabs" item-key="key" handle=".hb-reorder-grip" :animation="150" tag="div">
                <template #item="{ element: t }">
                    <div>
                        <div class="hb-reorder-row">
                            <span class="hb-reorder-grip" :title="__('drag_to_reorder')"><GripVertical :size="16" /></span>
                            <span class="flex-grow-1 text-truncate">{{ reorderLabel(t) }}</span>
                            <span v-if="t.kind === 'custom'" class="badge bg-info-subtle text-info me-1">{{ __('custom') }}</span>
                            <!-- Off keeps the tab in the builder but drops it from the API. -->
                            <div class="form-check form-switch m-0 me-1"
                                v-b-tooltip.hover :title="t.active === false ? __('inactive') : __('active')">
                                <input type="checkbox" class="form-check-input"
                                    :checked="t.active !== false"
                                    @change="t.active = $event.target.checked">
                            </div>
                            <!-- Only custom tabs own their name; system tabs read it from the category. -->
                            <button v-if="t.kind === 'custom'" type="button" class="btn btn-xs p-1"
                                @click="toggleReorderEdit(t.key)" :title="__('edit_custom_category')">
                                <Pen :size="14" />
                            </button>
                            <button v-if="t.kind !== 'all'" type="button" class="btn btn-xs text-danger p-1"
                                @click="removeReorderTab(t.key)" :title="__('delete')"><Trash2 :size="15" /></button>
                        </div>

                        <div v-if="reorderEditKey === t.key" class="hb-reorder-edit">
                            <label class="form-label small fw-bold">{{ __('category_name') }}</label>
                            <TranslatableInput v-if="languages.length === 1"
                                v-model="t.name" :languages="languages" :active-lang="languages[0].id"
                                :placeholder="__('category_name') + ' *'" />
                            <b-tabs v-else v-model="reorderLangTabIndex" content-class="mt-2" class="hb-block-lang-tabs mb-2">
                                <b-tab v-for="lang in languages" :key="'rcn-' + t.key + '-' + lang.id">
                                    <template #title>
                                        <span :class="{ 'text-primary fw-bold': lang.is_default }">{{ lang.name }}</span>
                                    </template>
                                    <TranslatableInput v-model="t.name" :languages="languages" :active-lang="lang.id"
                                        :placeholder="__('category_name') + (lang.is_default ? ' *' : '')" />
                                </b-tab>
                            </b-tabs>
                            <HbImageUpload :label="__('category_icon')" :model-value="t.icon_url"
                                @update:model-value="t.icon_url = $event" />
                        </div>
                    </div>
                </template>
            </draggable>
        </b-modal>

        <!-- Import a category design from another layout into the current tab. -->
        <b-modal v-model="importOpen" :title="__('clone_category_from_layout')" centered
            :ok-title="__('clone')" :cancel-title="__('cancel')"
            :ok-disabled="!importReady" @ok.prevent="applyImport">
            <p class="small text-muted mb-3">
                {{ __('importing_into') }}: <b>{{ tabLabel(activeTabKey) }}</b>
            </p>

            <div v-if="importLoading" class="text-center py-4"><b-spinner small></b-spinner></div>

            <template v-else-if="!importLayoutOptions.length">
                <p class="text-muted mb-0">{{ __('no_importable_layouts') }}</p>
            </template>

            <template v-else>
                <label class="form-label small fw-bold">{{ __('source_layout') }}</label>
                <AppSelect class="mb-3" v-model="importLayoutId" :options="importLayoutOptions"
                    :placeholder="__('select_layout')" @update:model-value="onImportLayoutChange" />

                <template v-if="importLayout">
                    <div class="btn-group btn-group-toggle segmented-toggle w-100 mb-3" role="group">
                        <label class="btn btn-outline-primary" :class="{ active: importSource === 'draft' }">
                            <input type="radio" class="btn-check" value="draft" v-model="importSource"
                                autocomplete="off" @change="onImportSourceChange">
                            {{ __('draft') }}
                        </label>
                        <label class="btn btn-outline-primary" :class="{ active: importSource === 'published' }"
                            :disabled="!importHasPublished">
                            <input type="radio" class="btn-check" value="published" v-model="importSource"
                                autocomplete="off" :disabled="!importHasPublished" @change="onImportSourceChange">
                            {{ __('published') }}
                        </label>
                    </div>

                    <template v-if="importLayout.home_type === 'category'">
                        <label class="form-label small fw-bold">{{ __('source_category') }}</label>
                        <AppSelect v-model="importTabKey" :options="importTabOptions"
                            :placeholder="__('select_category')" />
                        <p v-if="!importTabOptions.length" class="text-muted small mt-2 mb-0">
                            {{ __('no_records_found') }}
                        </p>
                    </template>
                    <p v-else class="text-muted small mb-0">
                        <b>{{ __('whole_layout') }}</b> — {{ __('single_layout') }}
                    </p>
                </template>

                <p class="text-muted small mt-3 mb-0">{{ __('import_replaces_current_tab') }}</p>
            </template>
        </b-modal>

        <!-- Add Category modal: choose type via radio, then fill only that section. -->
        <b-modal v-model="addCategoryOpen" :title="__('add_category')" centered
            :ok-title="__('add')" :cancel-title="__('cancel')"
            :ok-disabled="newCatKind === 'system' ? !newSystemCatId : !(newCustomName[defaultLang] || '').trim()"
            @ok.prevent="addCategory">
            <div class="btn-group btn-group-toggle segmented-toggle w-100 mb-3" role="group">
                <label class="btn btn-outline-primary" :class="{ active: newCatKind === 'system' }">
                    <input type="radio" class="btn-check" value="system" v-model="newCatKind" autocomplete="off">
                    {{ __('system_category') }}
                </label>
                <label class="btn btn-outline-primary" :class="{ active: newCatKind === 'custom' }">
                    <input type="radio" class="btn-check" value="custom" v-model="newCatKind" autocomplete="off">
                    {{ __('custom_category') }}
                </label>
            </div>

            <div v-if="newCatKind === 'system'">
                <label class="form-label small fw-bold">{{ __('select_category') }}</label>
                <AppSelect v-model="newSystemCatId" :options="systemCatOptions"
                    :placeholder="__('select_category')" />
                <small class="text-muted d-block mt-1">{{ __('system_category_tab_hint') }}</small>
            </div>

            <div v-else>
                <label class="form-label small fw-bold">{{ __('category_name') }}</label>
                <TranslatableInput v-if="languages.length === 1"
                    v-model="newCustomName" :languages="languages"
                    :active-lang="languages[0].id"
                    :placeholder="__('category_name') + ' *'" />
                <b-tabs v-else v-model="langTabIndex" content-class="mt-2" class="hb-block-lang-tabs mb-2">
                    <b-tab v-for="lang in languages" :key="'ccn-' + lang.id">
                        <template #title>
                            <span :class="{ 'text-primary fw-bold': lang.is_default }">{{ lang.name }}</span>
                        </template>
                        <TranslatableInput v-model="newCustomName" :languages="languages"
                            :active-lang="lang.id"
                            :placeholder="__('category_name') + (lang.is_default ? ' *' : '')" />
                    </b-tab>
                </b-tabs>
                <HbImageUpload :label="__('category_icon')" :model-value="newCustomIcon"
                    @update:model-value="newCustomIcon = $event" />
                <small class="text-muted d-block mt-1">{{ __('custom_category_tab_hint') }}</small>
            </div>
        </b-modal>

        <HomeBuilderWizard v-if="setupWizard" :existing-layouts="otherLayouts" :initial-layout="layout"
            @complete="onSetupComplete" @close="setupWizard = false" />

        <TemplatePicker v-if="templatePickerOpen" :default-lang="defaultLang"
            @close="templatePickerOpen = false" @pick="onTemplatePick" />
    </div>
</template>

<script>
import axios from 'axios';
import draggable from 'vuedraggable';
import SectionEditor from './components/SectionEditor.vue';
import LivePreview from './components/preview/LivePreview.vue';
import EffectFields from './components/EffectFields.vue';
import SeasonalThemes from './components/SeasonalThemes.vue';
import { THEMES, applyTheme } from './components/seasonalThemes.js';
import HbImageUpload from './components/HbImageUpload.vue';
import HomeBuilderWizard from './components/HomeBuilderWizard.vue';
import TemplatePicker from './components/TemplatePicker.vue';
import SectionTypeCard from './components/SectionTypeCard.vue';
import TranslatableInput from './components/TranslatableInput.vue';
import LiveScheduleModal from './components/LiveScheduleModal.vue';
import {
    ArrowLeft, Settings, Save, Rocket, Copy, Sparkles, Pen, CalendarClock, CalendarRange,
    Images, LayoutGrid, Package, PanelTop, Tags, Grid3x3, Image as ImageIcon, Heading, Store, Globe,
    GripVertical, Plus, Trash2, MousePointerClick, ChevronDown, ChevronUp, Bookmark, X, ArrowUpDown,
    MoreVertical, Info, Sun, Moon } from 'lucide-vue-next';
import {
    SECTION_TYPES, emptyConfig, newSection, normalizeGradient, normalizeConfig, genId, cloneAndReidSection, pageOptions, loadPickerData,
    MODULE_BUTTON_COLOR_KEYS, moduleColorErrors,
} from './homeBuilderHelpers.js';
import ColorInput from './components/ColorInput.vue';
import HbGroup from './components/HbGroup.vue';
import ChoiceChips from './components/ChoiceChips.vue';
import GradientEditor from './components/GradientEditor.vue';
import UnsavedChanges from '../../mixins/UnsavedChanges.js';

export default {
    name: 'HomeBuilderEditor',
    mixins: [UnsavedChanges],
    components: { SeasonalThemes, EffectFields,
        HbGroup, ChoiceChips, GradientEditor,
        draggable, SectionEditor, LivePreview, HbImageUpload, HomeBuilderWizard, TemplatePicker, TranslatableInput,
        SectionTypeCard, LiveScheduleModal,
        ColorInput,
        Info, ArrowLeft, Settings, Save, Rocket, Copy, Sparkles, Pen, CalendarClock, CalendarRange,
        Images, LayoutGrid, Package, PanelTop, Tags, Grid3x3, ImageIcon, Heading, Store, Globe,
        GripVertical, Plus, Trash2, MousePointerClick, ChevronDown, ChevronUp, Bookmark, X, ArrowUpDown,
        MoreVertical, Sun, Moon,
    },
    data() {
        return {
            layoutId: null,
            layout: null,
            gradientTheme: 'light',     // header gradient editor: which theme is being edited
            showModuleColorErrors: false, // module buttons: inline errors shown once a save was refused
            name: '',
            status: 'draft',
            dragging: false,
            languages: [],
            activeLang: null,
            langTabIndex: 0,
            defaultLang: null,
            draftConfig: emptyConfig(),
            branch: {},                 // category wise: tabKey -> config
            activeTabKey: '',
            allProducts: [],
            allCategories: [],
            allBrands: [],
            allSellers: [],
            allCountries: [],
            allPages: [],
            moduleName: '',
            previewModules: [],     // active modules, for the preview header's module row
            activeModuleId: null,
            liveScheduleOpen: false,
            previewPlatform: 'app',
            previewSource: 'draft',     // draft | published
            sectionTypes: SECTION_TYPES,
            loading: true,
            saving: false,
            publishing: false,
            // Scheduled auto-publish (UTC string from server; local input for the picker).
            scheduledPublishAt: null,
            showScheduleModal: false,
            scheduleInput: '',
            scheduling: false,
            copySource: '',
            setupWizard: false,
            otherLayouts: [],
            templatePickerOpen: false,
            // 3-column editor state.
            selectedSectionId: null,
            selectedIsHeader: false,
            addSectionOpen: false,
            // Ordered header tabs (system + custom) — source of truth for category-wise.
            categoryTabs: [],
            platformOptions: [
                { value: 'app', text: __('app', 'App') },
                { value: 'tablet', text: __('tablet', 'Tablet') },
                { value: 'web', text: __('web', 'Web') },
            ],
            addCategoryOpen: false,
            reorderOpen: false,
            reorderTabs: [],           // tentative copy edited in the reorder modal
            // Import a category design from another layout into the active tab.
            importOpen: false,
            importLoading: false,
            importLayouts: [],
            importLayoutId: '',
            importSource: 'draft',
            importTabKey: '',
            reorderEditKey: '',        // custom tab currently being renamed in that modal
            reorderLangTabIndex: 0,
            newCatKind: 'system',
            newSystemCatId: '',
            newCustomName: {},     // { langId: text } — multilang custom category name
            newCustomIcon: '',
        };
    },
    computed: {
        // Only layouts that actually carry a design are worth offering.
        importLayoutOptions() {
            return (this.importLayouts || [])
                .filter(l => Number(l.id) !== Number(this.layout.id))
                .map(l => ({ id: l.id, name: l.name + ' · ' + (l.home_type === 'category' ? __('category_wise_home') : __('module_based_home')) }));
        },
        importLayout() {
            return (this.importLayouts || []).find(l => Number(l.id) === Number(this.importLayoutId)) || null;
        },
        importHasPublished() {
            const l = this.importLayout;
            if (!l) return false;
            return l.home_type === 'category'
                ? !!Object.keys(l.category_layouts_published || {}).length
                : !!(l.published_json && Object.keys(l.published_json).length);
        },
        // Tabs of the SOURCE layout that hold a design in the chosen snapshot.
        importTabOptions() {
            const l = this.importLayout;
            if (!l || l.home_type !== 'category') return [];
            const map = this.importSource === 'published'
                ? (l.category_layouts_published || {})
                : (l.category_layouts_draft || {});
            const tabs = (this.importSource === 'published'
                ? l.category_tabs_published
                : l.category_tabs_draft) || [];

            const label = (key) => {
                const t = tabs.find(x => x && String(x.key) === String(key));
                if (t && t.kind === 'custom') return this.strVal(t.name) || __('custom_category');
                const cat = (this.allCategories || []).find(c => String(c.id) === String(key));
                return cat ? cat.name : ('#' + key);
            };
            return Object.keys(map)
                .filter(k => (map[k]?.sections || []).length)
                .map(k => ({ id: k, name: label(k) }));
        },
        importReady() {
            if (!this.importLayout || !this.activeTabKey) return false;
            return this.importLayout.home_type === 'category' ? !!this.importTabKey : true;
        },
        homeType() {
            return this.layout && this.layout.home_type === 'category' ? 'category' : 'module';
        },
        // Currently-selected section (Col 3 config panel), and its index in the list.
        selectedSectionIndex() {
            if (!this.selectedSectionId) return -1;
            return (this.activeConfig.sections || []).findIndex(s => s.id === this.selectedSectionId);
        },
        selectedSection() {
            const i = this.selectedSectionIndex;
            return i >= 0 ? this.activeConfig.sections[i] : null;
        },
        // Preview column follows the device so it doesn't reserve web-width for the
        // narrow app/tablet frames; the config panel takes the freed space.
        previewColClass() {
            // App/Tablet hug the device (less empty space beside), Web trimmed down a bit.
            return { app: 'col-12 col-lg-4', tablet: 'col-12 col-lg-4', web: 'col-12 col-lg-5' }[this.previewPlatform] || 'col-12 col-lg-5';
        },
        configColClass() {
            return { app: 'col-12 col-lg-5', tablet: 'col-12 col-lg-5', web: 'col-12 col-lg-4' }[this.previewPlatform] || 'col-12 col-lg-4';
        },
        // System categories not already added as a tab.
        systemCatOptions() {
            const used = new Set(this.categoryTabs.filter(t => t.kind === 'system').map(t => Number(t.category_id)));
            return (this.allCategories || [])
                .filter(c => !used.has(Number(c.id)))
                .map(c => ({ id: c.id, name: c.name }));
        },
        // datetime-local `min` — blocks scheduling in the past.
        nowLocal() {
            const p = n => String(n).padStart(2, '0');
            const d = new Date();
            return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
        },
        // Human-readable local rendering of the stored UTC schedule.
        scheduledLocalDisplay() {
            if (!this.scheduledPublishAt) return '';
            const d = new Date(this.scheduledPublishAt);
            return isNaN(d.getTime()) ? '' : d.toLocaleString();
        },
        // The working buffer the form + preview render. `previewSource` chooses which
        // source (draft / published) is loaded into it; both are editable.
        activeConfig() {
            return this.draftConfig;
        },
        // Module buttons: light theme column, then dark theme column.
        moduleThemeColumns() {
            return [
                { suffix: '', label: this.__('light_theme', 'Light theme') },
                { suffix: '_dark', label: this.__('dark_theme', 'Dark theme') },
            ];
        },
        // Module button colours per button kind (selected / other): background, icon, text.
        moduleButtonGroups() {
            return [
                { key: 'active', label: this.__('selected_button', 'Selected button'), rows: [
                    { key: 'module_active_bg_color', label: this.__('background', 'Background') },
                    { key: 'module_active_icon_color', label: this.__('icon', 'Icon') },
                    { key: 'module_active_text_color', label: this.__('text', 'Text') },
                ] },
                { key: 'other', label: this.__('other_buttons', 'Other buttons'), rows: [
                    { key: 'module_bg_color', label: this.__('background', 'Background') },
                    { key: 'module_icon_color', label: this.__('icon', 'Icon') },
                    { key: 'module_text_color', label: this.__('text', 'Text') },
                ] },
            ];
        },
        // Errors of the open config (shown after a refused save, then live while the admin fixes them).
        activeModuleColorErrors() {
            return this.showModuleColorErrors ? moduleColorErrors(this.activeConfig, (k, d) => this.__(k, d)) : {};
        },
        // Header background as one choice: solid | gradient | image (stored as background_theme + background_fill).
        headerBgMode() {
            const c = this.activeConfig || {};
            if (c.background_theme === 'image') return 'image';
            return c.background_fill === 'gradient' ? 'gradient' : 'solid';
        },
        previewConfig() {
            return this.draftConfig;
        },
        hasDraftContent() {
            if (!this.layout) return false;
            if (this.homeType === 'module') {
                const j = this.layout.draft_json;
                return !!(j && Array.isArray(j.sections) && j.sections.length);
            }
            return Object.keys(this.coerceMap(this.layout.category_layouts_draft)).length > 0;
        },
        hasPublished() {
            if (!this.layout) return false;
            if (this.homeType === 'module') {
                const j = this.layout.published_json;
                return !!(j && Array.isArray(j.sections) && j.sections.length);
            }
            return Object.keys(this.coerceMap(this.layout.category_layouts_published)).length > 0;
        },
        // Per-channel split is gone (layouts are single-channel) — always false.
        isSplit() {
            return false;
        },
        // Category tab keys for the active context.
        tabKeys() {
            if (!this.layout || this.homeType !== 'category') return [];
            return this.categoryTabs.map(t => t.key);
        },
        previewTabs() {
            const map = this.currentMap();
            return this.categoryTabs.filter(t => t.active !== false).map(t => {
                const cat = t.kind === 'system' ? this.allCategories.find(c => String(c.id) === String(t.category_id)) : null;
                const tabCfg = (map && map[t.key]) || {};
                return {
                    id: t.key,
                    name: this.tabLabel(t.key),
                    image_url: t.kind === 'custom' ? this.imgVal(t.icon_url) : (cat ? cat.image_url : ''),
                    header_icon_url: tabCfg.header_icon_url || '',
                    text_color: tabCfg.text_color || '',
                    text_color_dark: tabCfg.text_color_dark || '',
                };
            });
        },
        copyFromOptions() {
            if (this.homeType !== 'category') return [];
            const map = this.currentMap();
            return this.tabKeys
                .filter(k => k !== this.activeTabKey && map[k] && (map[k].sections || []).length)
                .map(k => ({ key: k, label: this.tabLabel(k) }));
        },
        // allProducts filtered to the layout's channel (channel-eligible + 'both' products).
        // Products offered in the section pickers. On a category-wise layout each tab
        // only offers its own category's products; the "All" tab offers everything.
        // Products can sit on a parent OR a child category, so a parent tab includes
        pickerProducts() {
            if (this.homeType !== 'category' || !this.activeTabKey) {
                return this.allProducts;
            }
            const rootId = Number(this.activeTabKey);
            if (!rootId) return this.allProducts;
            const allowed = this.subtreeCategoryIds(rootId);
            return this.allProducts.filter(p => allowed.has(Number(p.category_id)));
        },
        // Categories offered in the section pickers (category_section + product_slider
        // data_source=category). On a category-wise layout each tab offers only its own
        // header category subtree — the tab category itself plus every descendant — so a
        // parent tab includes its whole tree and a child tab includes its own subtree.
        // The "All" tab and non-category-wise layouts offer every category.
        pickerCategories() {
            if (this.homeType !== 'category' || !this.activeTabKey) {
                return this.allCategories;
            }
            const rootId = Number(this.activeTabKey);
            if (!rootId) return this.allCategories;
            const allowed = this.subtreeCategoryIds(rootId);
            return this.allCategories.filter(c => allowed.has(Number(c.id)));
        },
    },
    created() {
        this.layoutId = this.$route.params.id;
        if (!this.layoutId) {
            this.$router.replace('/home_builder');
            return;
        }
        this.init();
    },
    mounted() {
        // Collapse the admin sidebar while editing for more canvas width; restore on leave.
        const sb = document.getElementById('sidebar');
        this._sidebarWasActive = sb ? sb.classList.contains('active') : false;
        if (sb) sb.classList.remove('active');
        window.dispatchEvent(new Event('resize'));
    },
    beforeUnmount() {
        const sb = document.getElementById('sidebar');
        if (sb && this._sidebarWasActive) sb.classList.add('active');
        window.dispatchEvent(new Event('resize'));
    },
    methods: {
        // Dark-theme header gradient: "same as light" stores null; turning it off starts from a copy of the light one.
        // Module buttons "Dark theme: same as light": on clears the dark colours, off starts each blank one from the light one.
        toggleModuleDarkSame(same) {
            const cfg = this.activeConfig;
            cfg.module_colors_dark_same = same;
            MODULE_BUTTON_COLOR_KEYS.forEach((k) => {
                cfg[k + '_dark'] = same ? '' : (cfg[k + '_dark'] || cfg[k] || '');
            });
        },
        // Module buttons switch: off = system theme colours (the colours are kept, only unused).
        toggleModuleColors(on) {
            this.activeConfig.module_colors_enabled = on;
            if (typeof this.activeConfig.module_colors_dark_same !== 'boolean') this.activeConfig.module_colors_dark_same = true;
        },
        moduleColorError(key) {
            return this.activeModuleColorErrors[key] || '';
        },
        /**
         * Before a save / publish: every header config (the layout, or each category tab) with its module button
         * colours switched on needs every colour. On a gap, opens that tab's header settings at the Module buttons
         * card, shows the inline errors and a message, and returns false.
         */
        checkModuleColors() {
            this.persistCurrent();
            const t = (k, d) => this.__(k, d);
            let badKey = null;
            if (this.homeType === 'module') {
                if (Object.keys(moduleColorErrors(this.draftConfig, t)).length) badKey = '';
            } else {
                badKey = this.tabKeys.find(k => this.branch[k] && Object.keys(moduleColorErrors(this.branch[k], t)).length) ?? null;
            }
            if (badKey === null) return true;
            if (badKey !== '' && badKey !== this.activeTabKey) this.switchTab(badKey);
            this.showModuleColorErrors = true;
            this.selectHeader();
            this.$nextTick(() => {
                const el = this.$refs.moduleButtonsGroup;
                if (el && el.scrollIntoView) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
            const where = badKey !== '' ? ' (' + this.__('category', 'Category') + ': ' + this.tabLabel(badKey) + ')' : '';
            this.showError(this.__('module_button_colors_fix', 'Fill in every module button colour in the header settings (Header → Module buttons) before saving.') + where);
            return false;
        },
        setHeaderBgMode(mode) {
            const cfg = this.activeConfig;
            if (mode === 'image') { cfg.background_theme = 'image'; return; }
            cfg.background_theme = 'color';
            cfg.background_fill = mode;
        },
        toggleDarkGradient(same) {
            const cfg = this.activeConfig;
            cfg.background_gradient_dark = same ? null : JSON.parse(JSON.stringify(normalizeGradient(cfg.background_gradient)));
        },
        // Tracked state for the UnsavedChanges guard — the editable layout config
        // (name + working buffer + per-category maps + tab order). Warns before
        // leaving the editor with unsaved section/config edits.
        formState() {
            return {
                name: this.name,
                categoryTabs: this.categoryTabs,
                ...(this.homeType === 'module'
                    ? { draftConfig: this.draftConfig }
                    : { branch: this.prunedBranch() }),
            };
        },
        /**
         * Branch minus tabs that hold nothing but defaults. Opening a tab calls
         * A tab the user actually touched (even just its background) no longer
         * matches the pristine shape, so it stays in the snapshot.
         */
        normalizeBranch() {
            const walk = (map) => {
                Object.keys(map || {}).forEach((k) => {
                    const v = map[k];
                    if (!v || typeof v !== 'object') return;
                    // Split mode nests channel => { tabKey: config }.
                    if (!Object.prototype.hasOwnProperty.call(v, 'sections')) walk(v);
                    else map[k] = normalizeConfig(v);
                });
            };
            walk(this.branch);
        },
        prunedBranch() {
            if (!this._pristineConfigJson) {
                this._pristineConfigJson = JSON.stringify(normalizeConfig(emptyConfig()));
            }
            const prune = (map) => {
                const out = {};
                Object.keys(map || {}).forEach((k) => {
                    const v = map[k];
                    if (!v || typeof v !== 'object') return;
                    // Split mode nests channel => { tabKey: config }.
                    if (!Object.prototype.hasOwnProperty.call(v, 'sections')) {
                        const inner = prune(v);
                        if (Object.keys(inner).length) out[k] = inner;
                        return;
                    }
                    if (JSON.stringify(v) !== this._pristineConfigJson) out[k] = v;
                });
                return out;
            };
            return prune(this.branch);
        },
        // Set of category ids in the subtree rooted at rootId (the category itself
        // plus every descendant), from allCategories' parent_id links.
        subtreeCategoryIds(rootId) {
            const root = Number(rootId);
            const childrenOf = new Map();
            for (const c of this.allCategories) {
                const pid = Number(c.parent_id || 0);
                if (!childrenOf.has(pid)) childrenOf.set(pid, []);
                childrenOf.get(pid).push(Number(c.id));
            }
            const allowed = new Set([root]);
            const queue = [root];
            while (queue.length) {
                for (const kid of (childrenOf.get(queue.shift()) || [])) {
                    if (!allowed.has(kid)) { allowed.add(kid); queue.push(kid); }
                }
            }
            return allowed;
        },
        async init() {
            try {
                const [langRes, layoutRes, pageRes, picker, moduleRes] = await Promise.all([
                    axios.get(this.$apiUrl + '/active_languages'),
                    axios.get(this.$apiUrl + '/home_layouts/edit/' + this.layoutId),
                    axios.get(this.$apiUrl + '/page_layouts/options').catch(() => ({ data: { data: [] } })),
                    loadPickerData(),
                    axios.get(this.$apiUrl + '/modules').catch(() => ({ data: { data: [] } })),
                ]);

                this.languages = langRes.data?.data || [];
                const def = this.languages.find(l => l.is_default) || this.languages[0];
                this.defaultLang = def ? def.id : null;
                this.activeLang = this.defaultLang;

                this.allCategories = (picker.categories || []).map(c => ({
                    id: c.id, name: c.name, image_url: c.image_url || '',
                    parent_id: c.parent_id ? Number(c.parent_id) : 0, row_order: c.row_order || 0,
                }));
                this.allProducts = picker.products || [];
                this.allBrands = picker.brands || [];
                this.allSellers = picker.sellers || [];
                this.allCountries = picker.countries || [];
                this.allPages = pageOptions(pageRes.data?.data || []);

                const moduleId = Number(localStorage.getItem('active_module_id')) || 0;
                const mod = (moduleRes.data?.data || []).find(m => Number(m.id) === moduleId);
                this.moduleName = mod ? mod.name : '';
                this.activeModuleId = moduleId;
                this.previewModules = (moduleRes.data?.data || []).map(m => ({ id: m.id, name: m.name, image_url: m.image_url }));

                this.layout = layoutRes.data?.data;
                if (!this.layout) {
                    this.showError(__('home_layout_not_found'));
                    this.$router.replace('/home_builder');
                    return;
                }
                this.name = this.layout.name;
                this.status = this.layout.status;
                this.scheduledPublishAt = this.layout.scheduled_publish_at || null;
                this.buildEditingState();
                // Editor state loaded — snapshot the clean baseline for the unsaved-changes guard.
                this.captureFormBaseline();
            } catch (e) {
                this.showError(__('something_went_wrong'));
            } finally {
                this.loading = false;
            }
        },
        buildEditingState() {
            if (this.homeType !== 'module') {
                this.activeTabKey = this.tabKeys[0] || '';
            }
            // Default to editing the published snapshot when one exists.
            this.previewSource = this.hasPublished ? 'published' : 'draft';
            this.loadSource(this.previewSource);
            // Open the header settings in the config panel by default.
            this.selectHeader();
        },
        // Load a source (draft | published) into the editable working buffer.
        loadSource(source) {
            const clone = (v) => (v ? JSON.parse(JSON.stringify(v)) : null);
            if (this.homeType === 'module') {
                const j = source === 'published' ? this.layout.published_json : this.layout.draft_json;
                this.draftConfig = normalizeConfig(clone(j) || emptyConfig());
                return;
            }
            // category_wise — per-category maps. (Split mode is disabled, so flat map.)
            const map = source === 'published'
                ? this.layout.category_layouts_published
                : this.layout.category_layouts_draft;
            this.branch = this.coerceMap(clone(map) || {});
            // Normalize now, not on first visit: normalizeConfig() backfills ids
            this.normalizeBranch();
            this.buildCategoryTabs(source);   // ordered tabs (system + custom) for this source
            if (!this.activeTabKey || !this.tabKeys.includes(this.activeTabKey)) this.activeTabKey = this.tabKeys[0] || '';
            this.draftConfig = this.ensureTabConfig(this.activeTabKey);
        },
        setSource(source) {
            if (this.previewSource === source) return;
            this.previewSource = source;
            this.loadSource(source);
            // Switching source reloads the working buffer from that snapshot; re-baseline
            // so the toggle alone isn't read as an unsaved edit by the guard.
            this.captureFormBaseline();
        },
        openSetupWizard() {
            // Persist current draft state first so the user doesn't lose in-progress edits
            // when the wizard's save reloads init().
            if (!this.checkModuleColors()) return;
            this.saving = true;
            axios.post(this.$apiUrl + '/home_layouts/save', this.buildPayload())
                .then(() => axios.get(this.$apiUrl + '/home_layouts'))
                .then(res => {
                    const all = res.data?.data || [];
                    this.otherLayouts = all.filter(l => l.id !== this.layout.id);
                    this.setupWizard = true;
                })
                .catch(err => {
                    this.showError(err.response?.data?.message || __('something_went_wrong'));
                })
                .finally(() => { this.saving = false; });
        },
        onSetupComplete(payload) {
            this.saving = true;
            axios.post(this.$apiUrl + '/home_layouts/save', payload)
                .then(() => {
                    this.setupWizard = false;
                    this.showMessage('success', __('home_layout_saved_successfully'));
                    this.loading = true;
                    return this.init();
                })
                .catch(err => {
                    this.showError(err.response?.data?.message || __('something_went_wrong'));
                })
                .finally(() => { this.saving = false; });
        },
        coerceMap(val) {
            if (val == null) return {};
            if (Array.isArray(val)) {
                const obj = {};
                val.forEach((v, i) => { if (v != null) obj[String(i)] = v; });
                return obj;
            }
            return val;
        },
        currentMap() {
            return this.branch;
        },
        ensureTabConfig(key) {
            if (!key) return emptyConfig();
            const map = this.currentMap();
            map[key] = normalizeConfig(map[key] || emptyConfig());
            return map[key];
        },
        persistCurrent() {
            if (this.homeType === 'module' || !this.activeTabKey) return;
            this.currentMap()[this.activeTabKey] = this.draftConfig;
        },
        switchTab(key) {
            this.persistCurrent();
            this.activeTabKey = key;
            this.draftConfig = this.ensureTabConfig(key);
        },
        // Preview category rail / chip click → jump to that tab.
        onPreviewTabClick(id) {
            const key = String(id);
            if (this.tabKeys.includes(key)) this.switchTab(key);
        },
        tabLabel(key) {
            const tab = this.categoryTabs.find(t => t.key === key);
            if (tab && tab.kind === 'custom') return this.strVal(tab.name) || __('category');
            const cat = this.allCategories.find(c => String(c.id) === String(key));
            return cat ? cat.name : '#' + key;
        },
        strVal(v) {
            if (v == null) return '';
            if (typeof v === 'string') return v;
            return String(v[this.defaultLang] || Object.values(v).find(x => x && String(x).trim()) || '');
        },
        imgVal(v) {
            if (!v) return '';
            return typeof v === 'string' ? v : (v.app || v.web || v.tablet || '');
        },
        // Build the ordered tab list from the layout (source draft/published) or
        // backfill from the legacy category_ids.
        buildCategoryTabs(source) {
            const raw = source === 'published' ? this.layout.category_tabs_published : this.layout.category_tabs_draft;
            if (Array.isArray(raw) && raw.length) {
                // Tabs saved before the toggle existed have no flag — treat them as on.
                this.categoryTabs = JSON.parse(JSON.stringify(raw))
                    .map(t => ({ ...t, active: t.active !== false }));
                return;
            }
            const tabs = [];
            const orderIndex = new Map(this.allCategories.map((c, i) => [String(c.id), i]));
            const catIds = (this.layout.category_ids || []).map(String).slice()
                .sort((a, b) => (orderIndex.has(a) ? orderIndex.get(a) : 1e9) - (orderIndex.has(b) ? orderIndex.get(b) : 1e9));
            catIds.forEach(id => tabs.push({ key: id, kind: 'system', category_id: Number(id), active: true }));
            this.categoryTabs = tabs;
        },
        addCategory() {
            if (this.newCatKind === 'system') this.addSystemTab();
            else this.addCustomTab();
        },
        addSystemTab() {
            const id = Number(this.newSystemCatId);
            if (!id || this.categoryTabs.some(t => t.kind === 'system' && Number(t.category_id) === id)) {
                this.addCategoryOpen = false;
                return;
            }
            this.categoryTabs.push({ key: String(id), kind: 'system', category_id: id, active: true });
            this.newSystemCatId = '';
            this.addCategoryOpen = false;
            this.switchTab(String(id));
        },
        addCustomTab() {
            const name = { ...(this.newCustomName || {}) };
            if (!(name[this.defaultLang] || '').trim()) { this.showError(__('required')); return; }
            const key = 'custom-' + genId('cat');
            this.categoryTabs.push({ key, kind: 'custom', name, icon_url: this.newCustomIcon || '', active: true });
            this.newCustomName = {};
            this.newCustomIcon = '';
            this.addCategoryOpen = false;
            this.switchTab(key);
        },
        layoutHasDesign(l) {
            if (!l) return false;
            if (l.home_type === 'category') {
                const maps = [l.category_layouts_draft, l.category_layouts_published];
                return maps.some(m => Object.values(m || {}).some(c => (c?.sections || []).length));
            }
            return [l.draft_json, l.published_json].some(c => (c?.sections || []).length);
        },
        openImport() {
            this.importOpen = true;
            this.importLayoutId = '';
            this.importTabKey = '';
            this.importSource = 'draft';
            this.importLoading = true;
            axios.get(this.$apiUrl + '/home_layouts')
                .then(res => { this.importLayouts = res.data?.data || []; })
                .catch(() => { this.importLayouts = []; })
                .finally(() => { this.importLoading = false; });
        },
        onImportLayoutChange() {
            this.importTabKey = '';
            // The list endpoint returns metadata only; load the chosen layout's designs.
            const id = Number(this.importLayoutId);
            if (!id) return;
            const row = this.importLayouts.find(l => Number(l.id) === id);
            if (row && row._full) return;
            this.importLoading = true;
            axios.get(this.$apiUrl + '/home_layouts/edit/' + id)
                .then((res) => {
                    const full = res.data?.data;
                    if (!full) return;
                    this.importLayouts = this.importLayouts.map(l => (Number(l.id) === id ? { ...full, _full: true } : l));
                    this.importSource = this.importHasPublished && !this.importHasDraft() ? 'published' : 'draft';
                })
                .finally(() => { this.importLoading = false; });
            return;
            // Default to whichever snapshot actually has content.
            this.importSource = this.importHasPublished && !this.importHasDraft() ? 'published' : 'draft';
        },
        importHasDraft() {
            const l = this.importLayout;
            if (!l) return false;
            return l.home_type === 'category'
                ? Object.values(l.category_layouts_draft || {}).some(c => (c?.sections || []).length)
                : (l.draft_json?.sections || []).length > 0;
        },
        onImportSourceChange() {
            this.importTabKey = '';
        },
        /**
         * Copy the chosen design into the active tab. Section/block ids are stripped so
         * normalizeConfig() mints fresh ones — otherwise two tabs would share ids after
         * importing the same source twice.
         */
        applyImport() {
            if (!this.importLayout || !this.importReady) return;
            // Overwriting a tab's whole design is not undoable — make that explicit.
            this.$swal.fire({
                title: __('clone_category_confirm_title'),
                text: __('clone_category_confirm_text'),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: __('yes_clone_it'), cancelButtonText: __('cancel'),
            }).then(r => { if (r.value) this.doImport(); });
        },
        doImport() {
            const l = this.importLayout;
            if (!l || !this.importReady) return;

            let src;
            if (l.home_type === 'category') {
                const map = this.importSource === 'published'
                    ? (l.category_layouts_published || {})
                    : (l.category_layouts_draft || {});
                src = map[this.importTabKey];
            } else {
                src = this.importSource === 'published' ? l.published_json : l.draft_json;
            }
            if (!src) { this.showError(__('no_records_found')); return; }

            const copy = JSON.parse(JSON.stringify(src));
            (copy.sections || []).forEach(sec => {
                delete sec.id;
                (sec.blocks || []).forEach(b => delete b.id);
            });

            const cfg = normalizeConfig(copy);
            this.currentMap()[this.activeTabKey] = cfg;
            this.draftConfig = cfg;
            this.selectedSectionId = (cfg.sections[0] || {}).id || null;
            this.importOpen = false;
            this.showMessage('success', __('cloned_successfully'));
        },
        openReorder() {
            // Work on a copy — nothing changes until Apply.
            this.reorderTabs = JSON.parse(JSON.stringify(this.categoryTabs));
            this.reorderEditKey = '';
            this.reorderOpen = true;
        },
        // Label off the row itself: a custom tab being renamed here is not yet in
        // categoryTabs, so tabLabel(key) would show the old name.
        reorderLabel(t) {
            if (t.kind !== 'custom') return this.tabLabel(t.key);
            return this.strVal(t.name) || __('category');
        },
        toggleReorderEdit(key) {
            this.reorderEditKey = this.reorderEditKey === key ? '' : key;
            this.reorderLangTabIndex = 0;
        },
        removeReorderTab(key) {
            const i = this.reorderTabs.findIndex(t => t.key === key);
            if (i >= 0) this.reorderTabs.splice(i, 1);
        },
        applyReorder() {
            // A custom tab must keep a name in the default language.
            const unnamed = this.reorderTabs.find(
                t => t.kind === 'custom' && !String((t.name || {})[this.defaultLang] || '').trim()
            );
            if (unnamed) {
                this.reorderEditKey = unnamed.key;
                this.showError(__('required'));
                return;
            }
            // Commit order + any removals from the modal.
            const keptKeys = new Set(this.reorderTabs.map(t => t.key));
            (this.categoryTabs || []).forEach(t => {
                if (!keptKeys.has(t.key) && this.branch) delete this.branch[t.key];
            });
            this.categoryTabs = JSON.parse(JSON.stringify(this.reorderTabs));
            if (!this.tabKeys.includes(this.activeTabKey)) this.switchTab(this.tabKeys[0] || '');
            this.reorderEditKey = '';
            this.reorderOpen = false;
        },
        removeTab(key) {
            this.$swal.fire({
                title: __('are_you_sure'), text: __('you_want_be_able_to_revert_this'),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: __('yes_sure'), cancelButtonText: __('cancel'),
            }).then(r => {
                if (!r.value) return;
                const i = this.categoryTabs.findIndex(t => t.key === key);
                if (i >= 0) this.categoryTabs.splice(i, 1);
                if (this.branch) delete this.branch[key];
                if (this.activeTabKey === key) this.switchTab(this.tabKeys[0] || '');
            });
        },
        iconFor(type) {
            const t = SECTION_TYPES.find(x => x.value === type);
            return t ? t.icon : 'LayoutGrid';
        },
        selectSection(id) {
            this.selectedSectionId = id;
            this.selectedIsHeader = false;
        },
        selectHeader() {
            this.selectedIsHeader = true;
            this.selectedSectionId = null;
        },
        removeSelected() {
            if (this.selectedSectionIndex >= 0) this.removeSection(this.selectedSectionIndex);
        },
        addSection(type) {
            const s = newSection(type);
            this.draftConfig.sections.push(s);
            this.selectSection(s.id);      // open the new one in the config panel
            this.addSectionOpen = false;
        },
        onTemplatePick(section) {
            this.draftConfig.sections.push(section);
            this.selectedSectionId = section.id;
            this.templatePickerOpen = false;
            this.showMessage('success', __('template_added'));
        },
        onSaveTemplate(section) {
            this.$swal.fire({
                title: __('save_as_template'),
                input: 'text',
                inputLabel: __('template_name'),
                inputPlaceholder: __('enter_template_name'),
                showCancelButton: true,
                confirmButtonColor: 'var(--theme-primary-500)',
                                confirmButtonText: __('save'),
                cancelButtonText: __('cancel'),
                inputValidator: (val) => !val || !val.trim() ? __('required') : null,
            }).then((result) => {
                if (!result.isConfirmed) return;
                const sectionType = SECTION_TYPES.find(t => t.value === section.type) || {};
                const form = new FormData();
                form.append('name', result.value.trim());
                form.append('section_type', section.type);
                form.append('icon', sectionType.icon || '');
                form.append('section_json', JSON.stringify(section));
                axios.post(this.$apiUrl + '/home_layout_templates/save', form)
                    .then(() => {
                        this.showMessage('success', __('template_saved'));
                    })
                    .catch(err => {
                        this.showError(err.response?.data?.message || __('something_went_wrong'));
                    });
            });
        },
        // Seasonal theme on every category tab's header (each tab keeps its own sections and icon).
        applyThemeAll(themeKey) {
            const theme = THEMES.find(t => t.key === themeKey);
            if (!theme) return;
            const text = this.__('apply_theme_all_confirm', 'The header colours, effect and button animation of every category will be replaced by this theme. Your sections stay as they are.');
            this.$confirmAction(text).then(ok => {
                if (!ok) return;
                this.persistCurrent();
                this.tabKeys.forEach(key => applyTheme(this.ensureTabConfig(key), theme));
                this.draftConfig = this.ensureTabConfig(this.activeTabKey);
                this.showMessage('success', this.__('apply_theme_all_done', 'Theme applied to all categories. Save to keep it.'));
            });
        },
        applyCopy() {
            if (!this.copySource) return;
            const map = this.currentMap();
            const src = map[this.copySource];
            if (!src) return;
            const cloned = JSON.parse(JSON.stringify(src));
            // Re-id sections + blocks so drag/keys stay unique after copy.
            const stamp = () => 'c_' + Math.random().toString(36).slice(2, 9);
            (cloned.sections || []).forEach(sec => {
                sec.id = stamp();
                (sec.blocks || []).forEach(b => { b.id = stamp(); });
            });
            this.draftConfig = cloned;
            map[this.activeTabKey] = cloned;
            this.copySource = '';
            this.showMessage('success', __('layout_copied'));
        },
        platformOn(section, key) {
            return !section.platforms || section.platforms[key] !== false;
        },
        onlyPlatformLeft(section) {
            return this.platformOptions.filter(p => this.platformOn(section, p.value)).length === 1;
        },
        togglePlatform(section, key) {
            const next = { ...(section.platforms || {}) };
            next[key] = !this.platformOn(section, key);
            // A section on no platform at all is just a hidden section — keep one on.
            if (!next.app && !next.tablet && !next.web) return;
            section.platforms = next;
        },
        // Copy sits right under its source, with fresh section/block ids so the two
        // never share a key, and opens in the config panel.
        cloneSection(index) {
            const source = this.draftConfig.sections[index];
            if (!source) return;
            const copy = cloneAndReidSection(source);
            this.draftConfig.sections.splice(index + 1, 0, copy);
            this.selectSection(copy.id);
        },
        removeSection(index) {
            const removed = this.draftConfig.sections[index];
            if (!removed) return;
            this.$swal.fire({
                title: __('are_you_sure'), text: __('you_want_be_able_to_revert_this'),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: __('yes_sure'), cancelButtonText: __('cancel'),
            }).then(r => {
                if (!r.value) return;
                // Re-find by id: the confirm is async, so the index may have moved.
                const i = this.draftConfig.sections.findIndex(x => x.id === removed.id);
                if (i < 0) return;
                this.draftConfig.sections.splice(i, 1);
                if (removed.id === this.selectedSectionId) this.selectedSectionId = null;
            });
        },
        // `source` decides which snapshot the working buffer is written into.
        // Editing the published surface saves to *_published; editing the draft
        // surface saves to *_draft — the two never cross-contaminate.
        buildPayload(source = this.previewSource) {
            this.persistCurrent();
            const l = this.layout;
            const pub = source === 'published';
            const payload = {
                id: this.layoutId,
                name: this.name.trim() || l.name,
                home_type: this.homeType,
                category_ids: l.category_ids || [],
                is_active: l.is_active,
            };
            if (this.homeType === 'module') {
                payload[pub ? 'published_json' : 'draft_json'] = this.draftConfig;
            } else {
                payload[pub ? 'category_layouts_published' : 'category_layouts_draft'] = this.branch;
                // Ordered tabs (system + custom) + keep category_ids in sync (system tabs).
                payload[pub ? 'category_tabs_published' : 'category_tabs_draft'] = this.categoryTabs;
                payload.category_ids = this.categoryTabs
                    .filter(t => t.kind === 'system')
                    .map(t => Number(t.category_id));
            }
            return payload;
        },
        saveDraft() {
            this.persistCurrent();
            if (!this.checkModuleColors()) return;
            this.saving = true;
            axios.post(this.$apiUrl + '/home_layouts/save', this.buildPayload())
                .then(res => {
                    if (res.data?.data) {
                        this.status = res.data.data.status;
                        this.layout = { ...this.layout, ...res.data.data };
                    }
                    // Draft persisted — refresh the clean baseline so leaving won't warn.
                    this.captureFormBaseline();
                    this.showMessage('success', __('home_layout_saved_successfully'));
                })
                .catch(err => {
                    this.showError(err.response?.data?.message || __('something_went_wrong'));
                })
                .finally(() => { this.saving = false; });
        },
        publish() {
            this.persistCurrent();
            if (!this.checkModuleColors()) return;
            const live = this.previewSource === 'published';
            this.$swal.fire({
                title: live ? __('publish_changes') : __('publish_home_layout'),
                text: live ? __('publish_changes_confirm') : __('publish_home_layout_confirm'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: live ? __('publish_changes') : __('publish'),
                cancelButtonText: __('cancel'),
            }).then(result => {
                if (!result.isConfirmed) return;
                this.publishing = true;
                const source = live ? 'published' : 'draft';
                axios.post(this.$apiUrl + '/home_layouts/save', this.buildPayload(source))
                    .then(() => {
                        const form = new FormData();
                        form.append('id', this.layoutId);
                        form.append('from', source);
                        return axios.post(this.$apiUrl + '/home_layouts/publish', form);
                    })
                    .then(res => {
                        if (res.data?.data) {
                            this.status = res.data.data.status;
                            // Refresh published snapshot so it stays current.
                            this.layout = { ...this.layout, ...res.data.data };
                        }
                        this.previewSource = 'published';
                        // Layout persisted + published — refresh the clean baseline.
                        this.captureFormBaseline();
                        this.showMessage('success', __('home_layout_published_successfully'));
                    })
                    .catch(err => {
                        this.showError(err.response?.data?.message || __('something_went_wrong'));
                    })
                    .finally(() => { this.publishing = false; });
            });
        },

        onLiveScheduleSaved(row) {
            if (row) this.layout = { ...this.layout, ...row };
        },

        // ---- Scheduled publish ----
        pad(n) { return String(n).padStart(2, '0'); },
        // Stored UTC ISO -> local "YYYY-MM-DDTHH:mm" for the datetime-local input.
        utcToLocalInput(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (isNaN(d.getTime())) return '';
            return `${d.getFullYear()}-${this.pad(d.getMonth() + 1)}-${this.pad(d.getDate())}T${this.pad(d.getHours())}:${this.pad(d.getMinutes())}`;
        },
        // Local "YYYY-MM-DDTHH:mm" -> UTC "YYYY-MM-DD HH:mm:ss" for storage.
        localInputToUtc(local) {
            if (!local) return '';
            const d = new Date(local);
            if (isNaN(d.getTime())) return '';
            return `${d.getUTCFullYear()}-${this.pad(d.getUTCMonth() + 1)}-${this.pad(d.getUTCDate())} ${this.pad(d.getUTCHours())}:${this.pad(d.getUTCMinutes())}:00`;
        },
        openSchedule() {
            this.scheduleInput = this.utcToLocalInput(this.scheduledPublishAt);
            this.showScheduleModal = true;
        },
        saveSchedule() {
            const utc = this.localInputToUtc(this.scheduleInput);
            if (!utc) { this.showError(__('invalid_schedule_time')); return; }
            if (!this.checkModuleColors()) return;
            this.scheduling = true;
            // Persist the latest draft first so the scheduled publish ships current content.
            axios.post(this.$apiUrl + '/home_layouts/save', this.buildPayload())
                .then(() => {
                    const form = new FormData();
                    form.append('id', this.layoutId);
                    form.append('scheduled_publish_at', utc);
                    return axios.post(this.$apiUrl + '/home_layouts/schedule', form);
                })
                .then(res => {
                    this.scheduledPublishAt = res.data?.data?.scheduled_publish_at || null;
                    this.showScheduleModal = false;
                    // Draft was persisted before scheduling — refresh the clean baseline.
                    this.captureFormBaseline();
                    this.showMessage('success', __('home_layout_scheduled_successfully'));
                })
                .catch(err => {
                    this.showError(err.response?.data?.message || __('something_went_wrong'));
                })
                .finally(() => { this.scheduling = false; });
        },
        cancelSchedule() {
            this.$swal.fire({
                title: __('cancel_schedule'),
                text: __('cancel_schedule_confirm'),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: __('ok'),
                cancelButtonText: __('cancel'),
                confirmButtonColor: 'var(--theme-primary-500)',
                            }).then(result => {
                if (!result.value) return;
                this.scheduling = true;
                const form = new FormData();
                form.append('id', this.layoutId);
                form.append('scheduled_publish_at', '');
                axios.post(this.$apiUrl + '/home_layouts/schedule', form)
                    .then(() => {
                        this.scheduledPublishAt = null;
                        this.showMessage('success', __('home_layout_schedule_cancelled'));
                    })
                    .catch(err => {
                        this.showError(err.response?.data?.message || __('something_went_wrong'));
                    })
                    .finally(() => { this.scheduling = false; });
            });
        },
    },
};
</script>

<style scoped src="./editorShell.css"></style>
<style scoped>
.hb-hdr-uploads,
.hb-hdr-colors {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .5rem;
}
.hb-hdr-colors { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
.hb-hdr-grad {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 8px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
}
.hb-hdr-grad-top { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
/* Light / dark switch: two icon buttons (tooltip names them). */
.hb-hdr-grad-tabs {
    display: inline-flex; flex: none; padding: 2px; gap: 2px;
    border: 1px solid var(--ui-border); border-radius: 8px; background: var(--ui-surface);
}
.hb-hdr-grad-tabs button {
    display: inline-flex; align-items: center; justify-content: center; width: 28px; height: 24px; padding: 0;
    border: 0; border-radius: 6px; background: transparent; color: var(--ui-text-muted);
}
.hb-hdr-grad-tabs button:hover { color: var(--ui-text); }
.hb-hdr-grad-tabs button.is-on { background: var(--ui-primary-soft); color: var(--theme-primary-600); }
.hb-hdr-grad-tabs button:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 1px; }
.hb-hdr-grad-same { margin: 0; min-height: 0; font-size: .78rem; color: var(--ui-text); white-space: nowrap; }
.hb-hdr-grad-note { flex: 1 1 160px; margin: 0; font-size: .75rem; color: var(--ui-text-muted); }

.hb-modbtn-switch { margin: 0 0 6px; min-height: 0; font-size: .82rem; font-weight: 600; color: var(--ui-text); }
.hb-modbtn-note {
    display: flex; align-items: flex-start; gap: 6px; margin: 0 0 8px;
    font-size: .75rem; line-height: 1.35; color: var(--ui-text-muted);
}
.hb-modbtn-note-ico { flex: none; margin-top: 1px; color: var(--ui-text-subtle); }
/* Two vertical partitions: light theme | dark theme. Stack when the settings panel is narrow. */
.hb-modbtn-cols { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
@container (max-width: 400px) {
    .hb-modbtn-cols { grid-template-columns: minmax(0, 1fr); }
}
.hb-modbtn-col {
    display: flex; flex-direction: column; gap: 8px; min-width: 0; padding: 8px;
    border: 1px solid var(--ui-border); border-radius: var(--ui-radius); background: var(--ui-surface-muted);
}
.hb-modbtn-col-head {
    display: flex; align-items: center; gap: 6px; padding-bottom: 6px;
    border-bottom: 1px solid var(--ui-border);
    font-size: .78rem; font-weight: 700; color: var(--ui-heading);
}
.hb-modbtn-col-ico { flex: none; color: var(--theme-primary-500); }
.hb-modbtn-same { margin: 0; min-height: 0; font-size: .75rem; color: var(--ui-text); }
.hb-modbtn-grp { display: flex; flex-direction: column; gap: 6px; }
.hb-modbtn-grp + .hb-modbtn-grp { padding-top: 8px; border-top: 1px dashed var(--ui-border); }
.hb-modbtn-grp-t { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--ui-text-subtle); }
.hb-modbtn-item { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.hb-modbtn-l { font-size: .74rem; font-weight: 600; color: var(--ui-text-muted); }
.hb-modbtn-req { color: var(--theme-error-500); }
.hb-modbtn-err { font-size: .7rem; color: var(--theme-error-500); }
.hb-modbtn-item :deep(.hb-color-swatch) { width: 30px; height: 30px; flex-basis: 30px; padding: 2px; border-radius: 7px; }
.hb-modbtn-item :deep(.hb-color-text) { height: 30px !important; min-height: 30px !important; min-width: 0; font-size: .8rem; }
.hb-modbtn-item.has-error :deep(.hb-color-text),
.hb-modbtn-item.has-error :deep(.hb-color-swatch) { border-color: var(--theme-error-500) !important; }
.hb-hdr-lbl {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: .78rem;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: .3rem;
}
.hb-hdr-info { color: var(--ui-text-muted); cursor: help; }
.hb-hdr-icon { max-width: 160px; }
.hb-hdr-note { display: block; margin-top: .4rem; font-size: .72rem; color: var(--ui-text-muted); }
.hb-meta-chip {
    height: 26px;
    align-items: center;
    font-size: 12px;
    font-weight: 600;
    color: var(--ui-text-muted);
    background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border);
    border-radius: 999px;
    padding: 0 10px;
    white-space: nowrap;
}
.hb-meta-chip.is-default {
    font-weight: 700;
    color: var(--theme-primary-500);
    border-color: color-mix(in srgb, var(--theme-primary-500) 40%, transparent);
    background: color-mix(in srgb, var(--theme-primary-500) 8%, transparent);
}
.hb-tab-rail {
    display: flex;
    gap: .35rem;
    overflow-x: auto;
    padding-bottom: .25rem;
}
.hb-subhead .hb-tab-rail {
    margin-bottom: 0;
    padding-bottom: .5rem;
}
.hb-tab {
    flex: none;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface);
    border-radius: 1rem;
    padding: .25rem .8rem;
    font-size: .8rem;
    color: var(--ui-text);
}
.hb-tab.active {
    background: var(--theme-primary-500);
    border-color: var(--theme-primary-500);
    color: #fff;
}
/* Header settings card (copy layout + header background + text color + icon). */
.hb-header-card {
    background: var(--ui-surface);
    border: 1px solid var(--ui-border, #e6eaf2);
    border-radius: 12px;
    padding: 1rem;
    margin-bottom: 1rem;
}
.hb-header-card .hb-tab-bg-bar {
    margin-bottom: 0 !important;
}
.hb-header-card .hb-copy-bar {
    padding-bottom: .75rem;
    margin-bottom: .75rem !important;
    border-bottom: 1px solid var(--ui-border, #e6eaf2);
}
.hb-copy-bar {
    display: flex;
    align-items: center;
    gap: .5rem;
}
/* Header field: label + input, hint pushed to the bottom (below the field). */
.hb-fld { display: flex; flex-direction: column; }
.hb-fld > .hb-field-note { order: 9; margin-top: .35rem; }
/* Short "what is this field for" note under header fields. */
.hb-field-note {
    display: block;
    font-size: .72rem;
    color: var(--ui-text-muted, var(--ui-text-muted));
    margin-bottom: .4rem;
    line-height: 1.3;
}
.hb-copy-select {
    max-width: 220px;
}
.hb-add-section {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
    align-items: center;
    margin-top: .5rem;
    padding: .65rem;
    border: 1px dashed #ced4da;
    border-radius: .6rem;
}
.hb-readonly {
    pointer-events: none;
    opacity: .7;
    user-select: none;
}
</style>
<style scoped>
/* ===== 3-column editor ===== */
.hb-header-toggle {
    display: flex; align-items: center; gap: 6px; width: 100%;
    border: none; background: transparent; font-weight: 600; font-size: .82rem;
    color: var(--ui-text); padding: .35rem .1rem;
}
.hb-header-body { padding-top: .4rem; }

/* Category tab rail (draggable system + custom tabs). */
.hb-tab-rail { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-bottom: .5rem; }
.hb-tab-rail-inner { display: flex; flex-wrap: wrap; gap: .35rem; }
.hb-tab { display: inline-flex; align-items: center; gap: 2px; border: 1px solid var(--ui-border); border-radius: 999px; padding: 1px 4px 1px 2px; background: var(--ui-surface,#fff); }
.hb-tab.active { border-color: var(--theme-primary-500); background: color-mix(in srgb, var(--theme-primary-500) 8%, transparent); }
.hb-tab-grip { cursor: grab; color: var(--ui-text-muted); display: inline-flex; }
.hb-tab-btn { border: none; background: transparent; font-size: .72rem; padding: 2px 4px; color: var(--ui-text); white-space: nowrap; }
.hb-tab.active .hb-tab-btn { color: var(--theme-primary-500); font-weight: 600; }
.hb-tab-x { border: none; background: transparent; color: var(--ui-text-muted); display: inline-flex; padding: 0 2px; }
.hb-tab-x:hover { color: var(--bs-danger); }
.hb-tab-add { border: 1px dashed var(--theme-primary-500); background: transparent; color: var(--theme-primary-500); border-radius: 999px; font-size: .72rem; padding: 2px 8px; display: inline-flex; align-items: center; gap: 3px; }

/* Full-width category bar — sticks right under the top bar. */
.hb-cat-bar { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap;
    background: var(--ui-surface); border: 1px solid var(--ui-border);
    border-radius: .6rem; padding: .45rem .6rem; margin-bottom: .75rem;
    position: sticky; top: calc(var(--ui-header-h, 64px) + 3.4rem); z-index: 9; }
.hb-cat-bar-pills { display: flex; flex-wrap: wrap; gap: .35rem; min-width: 0; flex: 1 1 360px; }
.hb-cat-pill { border: 1px solid var(--ui-border); background: var(--ui-surface);
    color: var(--ui-text);
    border-radius: 999px; padding: 3px 12px; font-size: .78rem; white-space: nowrap;
    display: inline-flex; align-items: center; gap: 5px; }
.hb-cat-pill.inactive { opacity: .55; text-decoration: line-through; }
.hb-cat-pill.active { border-color: var(--theme-primary-500); background: color-mix(in srgb, var(--theme-primary-500) 10%, transparent); color: var(--theme-primary-500); font-weight: 600; }
.hb-cat-pill-badge { font-size: .58rem; text-transform: uppercase; letter-spacing: .3px;
    background: color-mix(in srgb, var(--theme-primary-500) 15%, transparent); color: var(--theme-primary-500); border-radius: 4px; padding: 0 4px; }
/* Actions stay on one line at the right of the pills (they wrapped below them with the icon above the label). */
.hb-cat-bar-actions { display: flex; gap: .4rem; flex: 0 0 auto; flex-wrap: nowrap; align-self: center; }
.hb-cat-bar-actions .btn { display: inline-flex; align-items: center; gap: .35rem; white-space: nowrap; }
/* The category bar sticks at a fixed offset below the top bar, which only fits while the top bar is one row
   (see editorShell.css). On narrower screens it scrolls away with the page. */
@media (max-width: 1499.98px) {
    .hb-cat-bar { position: static; }
}
/* Phones: one swipeable row of categories, with the actions wrapping under it. */
@media (max-width: 767.98px) {
    .hb-cat-bar-pills { flex: 1 1 100%; flex-wrap: nowrap; overflow-x: auto; padding-bottom: 2px; }
    .hb-cat-pill { flex: none; }
    .hb-cat-bar-actions { flex: 1 1 100%; flex-wrap: wrap; margin-left: 0 !important; }
    .hb-cat-bar-actions .btn { flex: 1 1 auto; justify-content: center; }
}
.hb-reorder-row { display: flex; align-items: center; gap: .6rem; padding: .5rem .25rem;
    border-bottom: 1px solid var(--ui-border); }
.hb-reorder-grip { cursor: grab; color: var(--ui-text-muted); display: inline-flex; }
/* Inline rename panel for a custom tab, expanded from the row's pencil. */
.hb-reorder-edit {
    border: 1px dashed var(--ui-border);
    border-radius: .5rem;
    padding: .75rem;
    margin: .25rem 0 .5rem 1.6rem;
    background: var(--ui-surface-muted);
}
</style>
