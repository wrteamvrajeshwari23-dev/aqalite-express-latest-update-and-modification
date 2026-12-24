<template>
    <div class="hb-editor">
        <!-- ===== Top bar ===== -->
        <div class="hb-topbar">
            <div class="hb-tb-left">
                <router-link :to="mode.base" class="hb-tb-back" :title="__('back')">
                    <ArrowLeft :size="16" />
                </router-link>
                <input type="text" class="form-control form-control-sm hb-name-input" v-model="name"
                    :placeholder="__('enter_page_name')">
                <span class="hb-tb-status" :class="status === 'published' ? 'is-live' : 'is-draft'">
                    <i></i>{{ status === 'published' ? __('published') : __('draft') }}
                </span>
                <span v-if="isSeller && page && page.is_default" class="hb-tb-status is-live" v-b-tooltip.hover
                    :title="__('store_page_hint', 'Opened from your store card and store links')">
                    <Store :size="12" />{{ __('store_page', 'Store page') }}
                </span>
            </div>
            <div class="hb-tb-right">
                <div class="hb-tb-seg" role="group">
                    <button type="button" :class="{ 'is-on': previewSource === 'draft' }"
                        @click="setSource('draft')">{{ __('edit_draft') }}</button>
                    <button type="button" :class="{ 'is-on': previewSource === 'published' }"
                        @click="setSource('published')">{{ __('edit_published') }}</button>
                </div>
                <span class="hb-tb-divider"></span>
                <button v-if="previewSource === 'draft'" class="hb-tb-btn"
                    @click="saveDraft" :disabled="saving || publishing">
                    <b-spinner small v-if="saving"></b-spinner>
                    <Save :size="15" v-else />
                    {{ __('save_draft') }}
                </button>
                <!-- Store pages: live window (not for the store page itself) and timed publish of the draft -->
                <template v-if="isSeller && $can(mode.perm + '_update')">
                    <button v-if="page && !page.is_default" class="hb-tb-btn" @click="liveScheduleOpen = true"
                        :disabled="saving || publishing" v-b-tooltip.hover :title="__('store_page_schedule', 'Store page schedule')">
                        <CalendarRange :size="15" /> {{ __('live_schedule') }}
                    </button>
                    <button v-if="previewSource === 'draft'" class="hb-tb-btn is-icon" :class="{ 'is-active': scheduledPublishAt }"
                        @click="openPublishSchedule" :disabled="saving || publishing"
                        v-b-tooltip.hover :title="scheduledPublishAt ? __('scheduled') : __('schedule_publish')" :aria-label="__('schedule_publish')">
                        <CalendarClock :size="16" />
                    </button>
                </template>
                <!-- Publish: draft mode promotes the draft; published mode pushes the live edits. -->
                <button class="hb-tb-btn is-primary" @click="publish" :disabled="saving || publishing"
                    v-if="$can(mode.perm + (isSeller ? '_update' : '_publish'))">
                    <b-spinner small v-if="publishing"></b-spinner>
                    <Rocket :size="15" v-else />
                    {{ previewSource === 'published' ? __('publish_changes') : __('publish') }}
                </button>
            </div>
        </div>

        <!-- Store pages: the draft will publish itself at this (local) time -->
        <div v-if="scheduledPublishAt" class="alert alert-info d-flex align-items-center gap-2 py-2 px-3 mb-2 small">
            <CalendarClock :size="16" />
            <span>{{ __('draft_will_publish_at') }} <strong>{{ fmtUtc(scheduledPublishAt) }}</strong></span>
            <button class="btn btn-sm btn-link text-danger p-0 ms-auto" @click="cancelPublishSchedule"
                :disabled="scheduling">{{ __('cancel_schedule') }}</button>
        </div>
        <!-- Store pages: live window summary -->
        <div v-if="isSeller && page && (page.starts_at || page.ends_at)" class="alert alert-secondary d-flex align-items-center gap-2 py-2 px-3 mb-2 small">
            <CalendarRange :size="16" />
            <span>{{ liveWindowText }}</span>
        </div>

        <b-modal v-model="publishScheduleOpen" :title="__('schedule_publish')" centered
            :ok-title="__('save')" :cancel-title="__('cancel')" :ok-disabled="scheduling || !scheduleInput"
            @ok.prevent="savePublishSchedule">
            <p class="text-muted small mb-2">{{ __('schedule_publish_note') }}</p>
            <label class="small" for="pb_schedule_at">{{ __('publish_date_and_time') }}</label>
            <AppDatePicker time id="pb_schedule_at" :min="nowLocal" v-model="scheduleInput" />
            <div class="alert alert-warning small mt-3 mb-0">{{ __('page_schedule_publish_warning', 'The current draft (saved now) goes live at that time. Edits made later only go out if you save them before then.') }}</div>
        </b-modal>

        <LiveScheduleModal v-if="isSeller" v-model="liveScheduleOpen" :layout="page" store
            api="/seller/page_builder" fallback-field="fallback_page_id" @saved="onLiveScheduleSaved" />

        <!-- Loading skeleton in the same 3-column shape so the layout doesn't jump. -->
        <div v-if="loading" class="hb-grid hb-skel">
            <div class="hb-col hb-col-list">
                <div class="skel skel-line" style="width:55%;height:.9rem;margin-bottom:1rem"></div>
                <div v-for="n in 6" :key="'pbskl-' + n" class="hb-skel-row">
                    <div class="skel hb-skel-grip"></div>
                    <div class="skel skel-line mb-0" style="flex:1"></div>
                    <div class="skel hb-skel-dot"></div>
                </div>
                <div class="skel hb-skel-add"></div>
            </div>
            <div class="hb-col hb-col-preview">
                <div class="skel hb-skel-preview"></div>
            </div>
            <div class="hb-col hb-col-config">
                <div class="hb-skel-config">
                    <div class="skel skel-line" style="width:50%;height:.95rem;margin-bottom:1.1rem"></div>
                    <div v-for="n in 5" :key="'pbskc-' + n" class="hb-skel-field">
                        <div class="skel skel-line" style="width:35%;margin-bottom:.5rem"></div>
                        <div class="skel hb-skel-input"></div>
                    </div>
                </div>
            </div>
        </div>

        <div v-else class="hb-grid" :class="'is-dev-' + previewPlatform">
            <!-- ===== Col 1: page settings row + sections ===== -->
            <div class="hb-col hb-col-list">
                <div class="hb-subhead">
                    <div class="alert py-2 px-3 mb-2 small d-flex align-items-center gap-2"
                        :class="previewSource === 'published' ? 'alert-info' : 'alert-secondary'">
                        <component :is="previewSource === 'published' ? 'Rocket' : 'Pen'" :size="14" />
                        {{ previewSource === 'published' ? __('editing_published_page') : __('editing_draft_page') }}
                    </div>
                </div>

                <!-- Page settings — selectable; its form opens in the right panel. -->
                <div class="hb-sec-row hb-header-row" :class="{ active: selectedIsSettings }" @click="selectSettings">
                    <span class="hb-sec-row-icon"><Settings :size="15" /></span>
                    <span class="hb-sec-row-title">{{ __('page_settings') }}</span>
                </div>

                <div class="d-flex align-items-center justify-content-between my-2">
                    <h6 class="mb-0 fw-bold">{{ __('sections') }}</h6>
                    <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                        @click="addSectionOpen = true">
                        <Plus :size="15" /> {{ __('add') }}
                    </button>
                </div>

                <div class="hb-sections">
                    <draggable v-model="draftConfig.sections" item-key="id" handle=".hb-row-grip"
                        :animation="180" ghost-class="hb-drag-ghost">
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

                    <p v-if="!draftConfig.sections.length" class="text-muted text-center py-3">
                        {{ __('no_sections_yet') }}
                    </p>
                </div>
            </div>

            <!-- ===== Col 2: live preview ===== -->
            <div class="hb-col hb-col-preview">
                <div class="hb-preview-sticky">
                    <LivePreview :config="draftConfig" :languages="languages" :active-lang="activeLang"
                        :default-lang="defaultLang" :all-products="allProducts" :all-categories="allCategories"
                        :all-brands="allBrands" :all-sellers="allSellers" :all-countries="allCountries"
                        :platform="previewPlatform" @update:platform="previewPlatform = $event"
                        variant="page" :page-title="previewTitle"
                        :header-color="headerColor" :title-color="titleColor" :header-color-dark="headerColorDark"
                        :title-color-dark="titleColorDark" :page-header="previewPageHeader"
                        :selected-section-id="selectedSectionId"
                        @edit-section="selectSection" />
                </div>
            </div>

            <!-- ===== Col 3: config panel (page settings OR selected section) ===== -->
            <div class="hb-col hb-col-config">
                <div class="hb-config-panel">
                    <template v-if="selectedIsSettings">
                        <div class="hb-config-head">
                            <Settings :size="16" />
                            <strong class="text-truncate">{{ __('page_settings') }}</strong>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-muted mb-1">{{ __('name') }}</label>
                            <input type="text" class="form-control form-control-sm" v-model="name"
                                :placeholder="__('enter_page_name')">
                            <small class="text-muted">{{ __('page_name_hint') }}</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-muted mb-1">{{ __('slug') }}</label>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control form-control-sm" v-model="slug" placeholder="diwali-sale">
                                <button type="button" class="btn btn-outline-secondary" @click="regenerateSlug"
                                    v-b-tooltip.hover :title="__('generate_from_name')"><RefreshCw :size="13" /></button>
                            </div>
                            <small class="text-muted">{{ __('page_slug_hint') }}</small>
                        </div>
                        <div class="mb-3">
                            <TranslatableInput v-if="languages.length === 1" :label="__('page_title')"
                                v-model="title" :languages="languages" :active-lang="languages[0].id" />
                            <template v-else>
                                <label class="form-label small text-muted mb-1">{{ __('page_title') }}</label>
                                <ul class="nav nav-tabs hb-block-lang-tabs mb-2" v-if="languages.length > 1">
                                    <li class="nav-item" v-for="(lang, idx) in languages" :key="'pt-' + lang.id">
                                        <a class="nav-link" href="javascript:void(0)"
                                            :class="{ active: langTabIndex === idx }" @click="langTabIndex = idx">
                                            <span :class="{ 'text-primary fw-bold': lang.is_default }">{{ lang.name }}</span>
                                        </a>
                                    </li>
                                </ul>
                                <template v-for="(lang, idx) in languages" :key="'pp-' + lang.id">
                                    <div v-show="langTabIndex === idx" class="mt-2">
                                        <TranslatableInput v-model="title" :languages="languages" :active-lang="lang.id" />
                                    </div>
                                </template>
                            </template>
                            <small class="text-muted">{{ isSeller ? __('store_page_title_hint', 'Shown in the app bar and the title band on the website. Empty = your store name.') : __('page_title_hint') }}</small>
                        </div>
                        <!-- Store pages: icons in the app bar (app, tablet) / title band (website) -->
                        <div v-if="isSeller" class="mb-3">
                            <label class="form-label small text-muted mb-1">{{ __('header_icons', 'Header icons') }}</label>
                            <div class="pb-header-opts">
                                <div v-for="opt in headerOptions" :key="opt.key" class="form-check form-switch hb-switch-row">
                                    <input class="form-check-input" type="checkbox" role="switch" :id="'pb-h-' + opt.key"
                                        v-model="settings[opt.key]">
                                    <label class="form-check-label small" :for="'pb-h-' + opt.key">
                                        {{ opt.label }} <small class="text-muted d-block">{{ opt.hint }}</small>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div v-if="isSeller" class="mb-3">
                            <div class="form-check form-switch hb-switch-row">
                                <input class="form-check-input" type="checkbox" role="switch" id="pb-h-show_reels"
                                    v-model="settings.show_reels">
                                <label class="form-check-label small" for="pb-h-show_reels">
                                    {{ __('show_store_reels', 'Store Scroll & Shop') }}
                                    <small class="text-muted d-block">{{ __('show_store_reels_hint', 'Show your Scroll & Shop videos on your store page (when Scroll & Shop is on)') }}</small>
                                </label>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">{{ __('page_header_color') }}</label>
                                <ColorInput show-hex placeholder="#FFFFFF" :model-value="headerColor"
                                    @update:model-value="headerColor = $event" />
                                <small class="text-muted">{{ __('page_header_color_hint') }}</small>
                                <label class="form-label small text-muted mb-1 mt-2">{{ __('page_header_color_dark') }}</label>
                                <ColorInput show-hex placeholder="" :model-value="headerColorDark"
                                    @update:model-value="headerColorDark = $event" />
                                <small class="text-muted">{{ __('dark_theme_color_hint') }}</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-muted mb-1">{{ __('page_title_color') }}</label>
                                <ColorInput show-hex placeholder="#111111" :model-value="titleColor"
                                    @update:model-value="titleColor = $event" />
                                <small class="text-muted">{{ __('page_title_color_hint') }}</small>
                                <label class="form-label small text-muted mb-1 mt-2">{{ __('page_title_color_dark') }}</label>
                                <ColorInput show-hex placeholder="" :model-value="titleColorDark"
                                    @update:model-value="titleColorDark = $event" />
                                <small class="text-muted">{{ __('dark_theme_color_hint') }}</small>
                            </div>
                        </div>
                        <div class="form-check form-switch hb-switch-row">
                            <label class="form-check-label small text-muted" for="pb-active">{{ __('active') }}</label>
                            <input class="form-check-input" type="checkbox" role="switch" id="pb-active"
                                v-model="isActive" :disabled="status !== 'published' || (isSeller && page && page.is_default)"
                                v-b-tooltip.hover :title="status !== 'published' ? __('only_published_page_can_be_activated') : ''">
                        </div>
                        <HbGroup :title="tr('page_effect', 'Effect on the whole page')" class="mt-3">
                            <EffectFields :cfg="draftConfig" />
                        </HbGroup>
                    </template>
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
                            <button v-if="!isSeller" type="button" class="btn btn-sm btn-outline-secondary"
                                @click="onSaveTemplate(selectedSection)" v-b-tooltip.hover :title="__('save_as_template')">
                                <Bookmark :size="14" />
                            </button>
                        </div>
                        <SectionEditor panel :section="selectedSection" :index="selectedSectionIndex"
                            :languages="languages" :default-lang="defaultLang" :all-products="allProducts"
                            :all-categories="allCategories" :all-brands="allBrands" :all-pages="allPages" :all-sellers="allSellers"
                            @save-template="onSaveTemplate" />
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
            <hr v-if="!isSeller">
            <button v-if="!isSeller" type="button" class="btn btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-1"
                @click="addSectionOpen = false; templatePickerOpen = true">
                <Sparkles :size="15" /> {{ __('use_template') }}
            </button>
        </b-modal>

        <TemplatePicker v-if="templatePickerOpen" :default-lang="defaultLang"
            @close="templatePickerOpen = false" @pick="onTemplatePick" />
    </div>
</template>

<script>
import axios from 'axios';
import draggable from 'vuedraggable';
import SectionEditor from '../HomeBuilder/components/SectionEditor.vue';
import LivePreview from '../HomeBuilder/components/preview/LivePreview.vue';
import TemplatePicker from '../HomeBuilder/components/TemplatePicker.vue';
import SectionTypeCard from '../HomeBuilder/components/SectionTypeCard.vue';
import TranslatableInput from '../HomeBuilder/components/TranslatableInput.vue';
import LiveScheduleModal from '../HomeBuilder/components/LiveScheduleModal.vue';
import { utcToLocalInput, localInputToUtc, formatUtc, trf } from '../HomeBuilder/scheduleHelpers.js';
import { forwardArrow } from '../../utils/direction';
import {
    ArrowLeft, Settings, Save, Rocket, Copy, Sparkles, Pen,
    Images, LayoutGrid, Package, Tags, Grid3x3, Image as ImageIcon, Heading, PanelTop, Store, Globe,
    GripVertical, Plus, Trash2, MousePointerClick, Bookmark, MoreVertical, RefreshCw, CalendarClock, CalendarRange,
} from 'lucide-vue-next';
import ColorInput from '../HomeBuilder/components/ColorInput.vue';
import HbGroup from '../HomeBuilder/components/HbGroup.vue';
import EffectFields from '../HomeBuilder/components/EffectFields.vue';
import {
    SECTION_TYPES, emptyConfig, pickEffectKeys, newSection, normalizeConfig, cloneAndReidSection, pageOptions, loadPickerData,
} from '../HomeBuilder/homeBuilderHelpers.js';
import UnsavedChanges from '../../mixins/UnsavedChanges.js';

/** Admin Page Builder vs seller Store pages (route meta.builder = 'seller'). */
const BUILDER_MODES = {
    admin: { api: '/page_layouts', base: '/page_builder', perm: 'page_builder', picker: null },
    seller: { api: '/seller/page_builder', base: '/seller/store_pages', perm: 'seller_page_builder', picker: '/seller/page_builder/picker_data' },
};
// Store pages: no "Nearby stores" section; links stay in the store (own product, category, list, page).
const SELLER_SECTION_EXCLUDE = ['seller_section'];
const SELLER_REDIRECT_TYPES = ['none', 'product', 'category', 'products', 'page'];
const HEADER_DEFAULTS = { show_search: true, show_share: true, show_cart: true, show_store_logo: false, show_store_info: false, show_reels: true };

/**
 * Page Builder editor: the Home Builder's 3-column shell (sections | preview |
 * config) over a single global tree of sections. No zone/channel, no category
 * tabs, no header background — a page is just its sections plus a title.
 */
export default {
    name: 'PageBuilderEditor',
    mixins: [UnsavedChanges],
    // Page images upload to their own folder (page_builder/, a seller's to page_builder/seller_<id>/), see
    // HbImageUpload. Store pages only link inside the store (RedirectPicker / BannerItemRow).
    provide() {
        const seller = this.$route.meta.builder === 'seller';
        return {
            hbUploadEndpoint: seller ? '/seller/page_builder/upload_image' : '/page_layouts/upload_image',
            hbRedirectTypes: seller ? SELLER_REDIRECT_TYPES : null,
        };
    },
    components: {
        draggable, SectionEditor, LivePreview, TemplatePicker, TranslatableInput, SectionTypeCard, ColorInput, LiveScheduleModal, HbGroup, EffectFields,
        CalendarClock, CalendarRange,
        ArrowLeft, Settings, Save, Rocket, Copy, Sparkles, Pen,
        Images, LayoutGrid, Package, Tags, Grid3x3, ImageIcon, Heading, PanelTop, Store, Globe,
        GripVertical, Plus, Trash2, MousePointerClick, Bookmark, MoreVertical, RefreshCw,
    },
    data() {
        return {
            pageId: null,
            page: null,
            name: '',
            slug: '',
            title: {},                 // {langId: text}
            headerColor: '#FFFFFF',
            titleColor: '',
            headerColorDark: '',
            titleColorDark: '',
            isActive: true,
            status: 'draft',
            languages: [],
            activeLang: null,
            langTabIndex: 0,
            defaultLang: null,
            draftConfig: emptyConfig(),
            allProducts: [],
            allCategories: [],
            allBrands: [],
            allSellers: [],
            allCountries: [],
            allPages: [],
            previewPlatform: 'app',
            previewSource: 'draft',     // draft | published
            sectionTypes: this.$route.meta.builder === 'seller'
                ? SECTION_TYPES.filter(t => !SELLER_SECTION_EXCLUDE.includes(t.value)) : SECTION_TYPES,
            settings: { ...HEADER_DEFAULTS },  // store pages: header icons
            store: null,                       // store pages: { store_name, logo_url, slug }
            // Store pages scheduling: timed publish of the draft (UTC from the API) and the live window modal.
            scheduledPublishAt: null,
            publishScheduleOpen: false,
            scheduleInput: '',
            scheduling: false,
            liveScheduleOpen: false,
            loading: true,
            saving: false,
            publishing: false,
            templatePickerOpen: false,
            selectedSectionId: null,
            selectedIsSettings: false,
            addSectionOpen: false,
            platformOptions: [
                { value: 'app', text: __('app', 'App') },
                { value: 'tablet', text: __('tablet', 'Tablet') },
                { value: 'web', text: __('web', 'Web') },
            ],
        };
    },
    computed: {
        isSeller() {
            return this.$route.meta.builder === 'seller';
        },
        mode() {
            return BUILDER_MODES[this.isSeller ? 'seller' : 'admin'];
        },
        headerOptions() {
            return [
                { key: 'show_search', label: __('show_search_icon', 'Search'), hint: __('show_search_icon_hint', 'Search inside your store') },
                { key: 'show_share', label: __('show_share_icon', 'Share'), hint: __('show_share_icon_hint', 'Share this page link') },
                { key: 'show_cart', label: __('show_cart_icon', 'Cart'), hint: __('show_cart_icon_hint', 'Cart with the item count (app; the website header has its own)') },
                { key: 'show_store_logo', label: __('show_store_logo', 'Store logo'), hint: __('show_store_logo_hint', 'Your logo before the title') },
                { key: 'show_store_info', label: __('show_store_info_icon', 'Store info'), hint: __('show_store_info_icon_hint', 'Address, timings and rating') },
            ];
        },
        nowLocal() {
            return utcToLocalInput(new Date().toISOString());
        },
        liveWindowText() {
            const p = this.page || {};
            const parts = [p.starts_at ? trf('live_x', { time: formatUtc(p.starts_at) }) : __('live_now')];
            if (p.ends_at) {
                parts.push(trf('closes_x', { time: formatUtc(p.ends_at) }));
                parts.push(trf('then_x', { name: p.fallback_page ? p.fallback_page.name : __('your_store_page', 'Your store page') }));
            }
            return __('store_page_while_live', 'Store page while live:') + ' ' + parts.join(' ' + forwardArrow() + ' ');
        },
        previewPageHeader() {
            if (!this.isSeller) return null;
            return { ...this.settings, logo_url: (this.store && this.store.logo_url) || '' };
        },
        selectedSectionIndex() {
            return this.draftConfig.sections.findIndex(s => s.id === this.selectedSectionId);
        },
        selectedSection() {
            return this.selectedSectionIndex >= 0 ? this.draftConfig.sections[this.selectedSectionIndex] : null;
        },
        hasPublished() {
            const j = this.page && this.page.published_json;
            return !!(j && Array.isArray(j.sections) && j.sections.length);
        },
        // Title in the preview's language, falling back to the default language, then the name.
        previewTitle() {
            const t = this.title || {};
            return t[this.activeLang] || t[this.defaultLang] || Object.values(t).find(v => v)
                || (this.isSeller && this.store ? this.store.store_name : this.name);
        },
    },
    created() {
        this.pageId = this.$route.params.id;
        if (!this.pageId) {
            this.$router.replace(this.mode.base);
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
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        // Tracked state for the UnsavedChanges guard.
        formState() {
            return {
                name: this.name, slug: this.slug, title: this.title, isActive: this.isActive, settings: this.settings,
                headerColor: this.headerColor, titleColor: this.titleColor, headerColorDark: this.headerColorDark, titleColorDark: this.titleColorDark, draftConfig: this.draftConfig,
            };
        },
        async init() {
            try {
                const [langRes, pageRes, picker, pagesRes] = await Promise.all([
                    axios.get(this.$apiUrl + '/active_languages'),
                    axios.get(this.$apiUrl + this.mode.api + '/edit/' + this.pageId),
                    loadPickerData(this.mode.picker),
                    axios.get(this.$apiUrl + this.mode.api + '/options').catch(() => ({ data: { data: [] } })),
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
                this.store = picker.store || null;
                // A page may link to another page, never to itself.
                this.allPages = pageOptions(pagesRes.data?.data || []).filter(p => String(p.id) !== String(this.pageId));

                this.page = pageRes.data?.data;
                if (!this.page) {
                    this.showError(__('page_not_found'));
                    this.$router.replace(this.mode.base);
                    return;
                }
                this.name = this.page.name;
                this.slug = this.page.slug || '';
                this.title = { ...(this.page.title || {}) };
                this.headerColor = this.page.header_color || '#FFFFFF';
                this.titleColor = this.page.title_color || '';
                this.headerColorDark = this.page.header_color_dark || '';
                this.titleColorDark = this.page.title_color_dark || '';
                this.isActive = !!this.page.is_active;
                this.settings = { ...HEADER_DEFAULTS, ...(this.page.settings || {}) };
                this.scheduledPublishAt = this.page.scheduled_publish_at || null;
                this.status = this.page.status;
                // Default to editing the published snapshot when one exists.
                this.previewSource = this.hasPublished ? 'published' : 'draft';
                this.loadSource(this.previewSource);
                this.selectSettings();
                this.captureFormBaseline();
            } catch (e) {
                this.showError(__('something_went_wrong'));
            } finally {
                this.loading = false;
            }
        },
        // Server-side slugify of the current name (same rule products use).
        regenerateSlug() {
            const text = (this.name || '').trim();
            if (!text) return;
            axios.get(this.$apiUrl + '/create_slug/' + encodeURIComponent(text))
                .then(res => { this.slug = res.data?.data || this.slug; })
                .catch(() => {});
        },
        // Load a source (draft | published) into the editable working buffer.
        loadSource(source) {
            const j = source === 'published' ? this.page.published_json : this.page.draft_json;
            this.draftConfig = normalizeConfig(j ? JSON.parse(JSON.stringify(j)) : emptyConfig());
        },
        setSource(source) {
            if (this.previewSource === source) return;
            this.previewSource = source;
            this.loadSource(source);
            // The toggle alone must not read as an unsaved edit.
            this.captureFormBaseline();
        },
        iconFor(type) {
            const t = SECTION_TYPES.find(x => x.value === type);
            return t ? t.icon : 'LayoutGrid';
        },
        selectSection(id) {
            this.selectedSectionId = id;
            this.selectedIsSettings = false;
        },
        selectSettings() {
            this.selectedIsSettings = true;
            this.selectedSectionId = null;
        },
        addSection(type) {
            const s = newSection(type);
            this.draftConfig.sections.push(s);
            this.selectSection(s.id);
            this.addSectionOpen = false;
        },
        onTemplatePick(section) {
            this.draftConfig.sections.push(section);
            this.selectSection(section.id);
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
                    .then(() => { this.showMessage('success', __('template_saved')); })
                    .catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); });
            });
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
        fmtUtc(v) { return formatUtc(v); },
        onLiveScheduleSaved(row) {
            if (row) this.page = { ...this.page, ...row };
            if (row && 'is_active' in row) this.isActive = !!row.is_active;
        },
        openPublishSchedule() {
            this.scheduleInput = utcToLocalInput(this.scheduledPublishAt);
            this.publishScheduleOpen = true;
        },
        // Saves the draft first, so the timed publish ships what is on screen now.
        savePublishSchedule() {
            const utc = localInputToUtc(this.scheduleInput);
            if (!utc) { this.showError(__('invalid_schedule_time')); return; }
            this.scheduling = true;
            axios.post(this.$apiUrl + this.mode.api + '/save', this.buildPayload('draft'))
                .then(res => {
                    if (res.data?.status === 0) throw new Error(res.data?.message);
                    const form = new FormData();
                    form.append('id', this.pageId);
                    form.append('scheduled_publish_at', utc);
                    return axios.post(this.$apiUrl + this.mode.api + '/schedule', form);
                })
                .then(res => {
                    if (res.data?.status === 0) throw new Error(res.data?.message);
                    this.scheduledPublishAt = res.data?.data?.scheduled_publish_at || null;
                    this.publishScheduleOpen = false;
                    this.captureFormBaseline();
                    this.showMessage('success', res.data?.message || __('page_publish_scheduled'));
                })
                .catch(err => { this.showError(err.response?.data?.message || err.message || __('something_went_wrong')); })
                .finally(() => { this.scheduling = false; });
        },
        cancelPublishSchedule() {
            this.scheduling = true;
            const form = new FormData();
            form.append('id', this.pageId);
            form.append('scheduled_publish_at', '');
            axios.post(this.$apiUrl + this.mode.api + '/schedule', form)
                .then(res => {
                    if (res.data?.status === 0) throw new Error(res.data?.message);
                    this.scheduledPublishAt = null;
                    this.showMessage('success', res.data?.message || __('page_schedule_cancelled'));
                })
                .catch(err => { this.showError(err.response?.data?.message || err.message || __('something_went_wrong')); })
                .finally(() => { this.scheduling = false; });
        },
        // `source` decides which snapshot the working buffer is written into.
        buildPayload(source = this.previewSource) {
            const payload = {
                id: this.pageId,
                name: this.name.trim() || this.page.name,
                slug: this.slug.trim(),
                title: this.title || {},
                header_color: this.headerColor || '#FFFFFF',
                title_color: this.titleColor || '',
                header_color_dark: this.headerColorDark || '',
                title_color_dark: this.titleColorDark || '',
                is_active: this.isActive ? 1 : 0,
            };
            if (this.isSeller) payload.settings = { ...this.settings };
            payload[source === 'published' ? 'published_json' : 'draft_json'] = { sections: this.draftConfig.sections, ...pickEffectKeys(this.draftConfig) };
            return payload;
        },
        saveDraft() {
            this.saving = true;
            axios.post(this.$apiUrl + this.mode.api + '/save', this.buildPayload())
                .then(res => {
                    if (res.data?.status === 0) {
                        this.showError(res.data?.message || __('something_went_wrong'));
                        return;
                    }
                    if (res.data?.data) {
                        this.status = res.data.data.status;
                        this.page = { ...this.page, ...res.data.data };
                    }
                    this.captureFormBaseline();
                    this.showMessage('success', __('page_saved_successfully'));
                })
                .catch(err => { this.showError(err.response?.data?.message || __('something_went_wrong')); })
                .finally(() => { this.saving = false; });
        },
        publish() {
            const live = this.previewSource === 'published';
            this.$swal.fire({
                title: live ? __('publish_changes') : __('publish_page'),
                text: live ? __('publish_changes_confirm') : __('publish_page_confirm'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: live ? __('publish_changes') : __('publish'),
                cancelButtonText: __('cancel'),
            }).then(result => {
                if (!result.isConfirmed) return;
                this.publishing = true;
                const source = live ? 'published' : 'draft';
                axios.post(this.$apiUrl + this.mode.api + '/save', this.buildPayload(source))
                    .then(res => {
                        if (res.data?.status === 0) throw new Error(res.data?.message);
                        const form = new FormData();
                        form.append('id', this.pageId);
                        form.append('from', source);
                        return axios.post(this.$apiUrl + this.mode.api + '/publish', form);
                    })
                    .then(res => {
                        if (res.data?.status === 0) throw new Error(res.data?.message);
                        if (res.data?.data) {
                            this.status = res.data.data.status;
                            this.page = { ...this.page, ...res.data.data };
                        }
                        this.previewSource = 'published';
                        this.scheduledPublishAt = null; // publishing now replaces a timed publish
                        this.captureFormBaseline();
                        this.showMessage('success', __('page_published_successfully'));
                    })
                    .catch(err => {
                        this.showError(err.response?.data?.message || err.message || __('something_went_wrong'));
                    })
                    .finally(() => { this.publishing = false; });
            });
        },
    },
};
</script>

<style scoped src="../HomeBuilder/editorShell.css"></style>
<style scoped>
/* !important: the global .form-switch rules (padding + negative input margin) otherwise pull the toggle over the label.
   Two classes on the row so these also beat the body.rtl .form-switch rules. */
.hb-switch-row.form-switch {
    display: flex;
    align-items: center;
    gap: .5rem;
    padding: 0 !important;
}
.hb-switch-row.form-switch .form-check-input {
    float: none;
    margin: 0 !important;
}
.hb-switch-row.form-switch .form-check-label {
    margin: 0 !important;
}
.pb-header-opts {
    display: grid;
    gap: .55rem;
    padding: .65rem .75rem;
    border: 1px solid var(--ui-border);
    border-radius: 8px;
}
.pb-header-opts .hb-switch-row.form-switch { align-items: flex-start; }
.pb-header-opts .hb-switch-row.form-switch .form-check-input { margin-top: 2px !important; flex: none; }
</style>
