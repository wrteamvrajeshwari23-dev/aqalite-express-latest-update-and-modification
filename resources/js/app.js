import "./PanelStorage"; // first: per-panel sign-in keys before anything reads them
import Auth from "./Auth";
import { loginPathFor, rememberIntended } from "./IntendedUrl.js";
import { loadTheme, themeColor, themeChartColors } from "./ThemePalette";
import { installEditorTheme } from "./EditorTheme";
import './bootstrap';
import { createApp, h } from 'vue';
import { RouterView } from 'vue-router'
import router from './router'
import { createBootstrap } from 'bootstrap-vue-next';
import * as BvnComponents from 'bootstrap-vue-next/components';
import { vBToggle } from 'bootstrap-vue-next/directives';
import { vBTooltipHtml as vBTooltip } from './utils/bTooltip';
import 'bootstrap-vue-next/dist/bootstrap-vue-next.css';
import BTableCompat from './components/BTableCompat.vue';
import BTabsCompat from './components/BTabsCompat';
import BaseIcon from './components/BaseIcon.vue';
import CustomFieldDate from './components/CustomFieldDate.vue';
import OsmMapPicker from './components/OsmMapPicker.vue';
import GooglePlaceSearch from './components/GooglePlaceSearch.vue';
import TableCount from './components/TableCount.vue';
import DataTable from './components/DataTable.vue';
import ApiDataTable from './components/ApiDataTable.vue';
import TableCell from './components/TableCell.vue';
import TablePager from './components/TablePager.vue';
import ReorderToggle from './components/ReorderToggle.vue';
import ModuleIcon from './components/ModuleIcon.vue';
import CommandPalette from './components/CommandPalette.vue';
import AppSelect from './components/AppSelect.vue';
import AppDatePicker from './components/AppDatePicker.vue';
import AppDateRange from './components/AppDateRange.vue';
import ItemsBgColors from './components/ItemsBgColors.vue';
import Skeleton from './components/skeleton';
import { installLoadingFeedback } from './utils/loadingFeedback';
import { applyDirection } from './utils/direction';
import { installDemoMode } from './utils/demoMode';
import { installLanguageCount } from './utils/languageCount';
import { restore as restoreMediaQueue, onQueueDone as onMediaQueueDone } from './utils/mediaUploadQueue';
import Multiselect from 'vue-multiselect';
import draggable from 'vuedraggable';
import { FormWizard, TabContent } from 'vue3-form-wizard';

import Swal from 'sweetalert2/dist/sweetalert2.js';
import moment from 'moment';
import toastr from 'toastr';
import Select2 from 'vue3-select2-component';
import jQuery from 'jquery';
import installSelect2 from 'select2/dist/js/select2.full';

// select2 is a UMD file: webpack used its AMD branch, which attached $.fn.select2 to jQuery by itself.
// Under Vite it takes the CommonJS branch, which only exports this installer, so run it on the jQuery
// instance that vue3-select2-component imports.
installSelect2(window, jQuery);
// es modules
import { EDITOR_PLUGINS, EDITOR_TOOLBAR, EDITOR_FONT_SIZES, editorUploadOptions } from './utils/editorConfig.js';
import RichEditor from './components/RichEditor.vue';
import PageHeader from './components/PageHeader.vue';
import SearchBox from './components/SearchBox.vue';
import ExportCsvButton from './components/ExportCsvButton.vue';
import BulkActionBar from './components/BulkActionBar.vue';
import EmptyState from './components/EmptyState.vue';
import ColumnPicker from './components/ColumnPicker.vue';
import SavedViews from './components/SavedViews.vue';
import { installTabSync } from './utils/tabSync';
import CartReminderModal from './components/CartReminderModal.vue';
import RowActions from './components/RowActions.vue';
import PwaInstallPrompt from './components/PwaInstallPrompt.vue';

import Permissions from './mixins/Permissions';


import { useToast } from 'vue-toast-notification';
import FileDropZone from './components/FileDropZone.vue';
import AppPagination from './components/AppPagination.vue';
import { installPasteUpload } from './utils/pasteUpload.js';
import { installUploadPreview } from './utils/imagePreview.js';
import { installFormValidation } from './utils/formValidation.js';
import 'vue-toast-notification/dist/theme-sugar.css';
import VueGoogleMaps, { Map as GMapMap, Marker as GMapMarker, InfoWindow as GMapInfoWindow, Autocomplete as GMapAutocomplete } from 'vue-google-maps-community-fork';


import VueFormWizard from 'vue3-form-wizard';
import 'vue3-form-wizard/dist/vue3-form-wizard.css';
import 'vue-multiselect/dist/vue-multiselect.min.css';
import { setGmapApiLoader } from './utils/gmapApi';

// The root renders <router-view> itself (the runtime-only build cannot compile the in-DOM template).
// After a new build is deployed, a tab that is still running the previous build cannot load the page
// chunks it asks for (their hashed file names are gone), and the screen stays blank. Reload once so
// the tab picks up the current build; the session flag stops a reload loop if a chunk is truly missing.
window.addEventListener('vite:preloadError', (event) => {
    if (sessionStorage.getItem('chunkReloadAt')) return;
    sessionStorage.setItem('chunkReloadAt', String(Date.now()));
    event.preventDefault();
    window.location.reload();
});
window.addEventListener('load', () => setTimeout(() => sessionStorage.removeItem('chunkReloadAt'), 10000));

// <html dir/lang> from the remembered language (login and other pages without the header included);
// VerticalHeader re-applies it once the language list confirms the language's direction.
applyDirection();

const app = createApp({ render: () => [h(RouterView), h(PwaInstallPrompt)] });
const globals = app.config.globalProperties;


app.use(VueFormWizard);

app.component('base-icon', BaseIcon);
app.component('file-drop-zone', FileDropZone);
app.component('app-pagination', AppPagination);
app.component('custom-field-date', CustomFieldDate);
app.component('osm-map-picker', OsmMapPicker);
app.component('google-place-search', GooglePlaceSearch);
app.component('table-count', TableCount);
app.component('data-table', DataTable);
app.component('api-data-table', ApiDataTable);
app.component('table-cell', TableCell);
app.component('table-pager', TablePager);
app.component('rich-editor', RichEditor);
app.component('page-header', PageHeader);
app.component('search-box', SearchBox);
app.component('export-csv-button', ExportCsvButton);
app.component('bulk-action-bar', BulkActionBar);
app.component('empty-state', EmptyState);
app.component('column-picker', ColumnPicker);
app.component('saved-views', SavedViews);
app.component('cart-reminder-modal', CartReminderModal);
app.component('row-actions', RowActions);
app.component('reorder-toggle', ReorderToggle);
app.component('module-icon', ModuleIcon);
app.component('command-palette', CommandPalette);
app.component('AppSelect', AppSelect);
app.component('AppDatePicker', AppDatePicker);
app.component('AppDateRange', AppDateRange);
app.component('ItemsBgColors', ItemsBgColors);
app.use(Skeleton);
// Top progress bar + route-level page skeleton (see utils/loadingFeedback.js).
installLoadingFeedback({ router, axios: window.axios });


import CryptoJS from "crypto-js";

const secretKey = "ewgrrtoecaemr";

function decryptMapApiKey(encryptedKey) {
    if (!encryptedKey || typeof encryptedKey !== 'string') return null;
    try {
        const bytes = CryptoJS.AES.decrypt(encryptedKey, secretKey);
        const decrypted = bytes.toString(CryptoJS.enc.Utf8);
        return decrypted || null;
    } catch (error) {
        // Suppress console error as the key might just be unencrypted
        return null;
    }
}

// Example usage
let decryptedKey = decryptMapApiKey(window.MapApiKey);
let decryptedMapKey = decryptMapApiKey(window.GoogleMapApiKey);

app.use(VueGoogleMaps, {
    load: {
        key: window.GoogleMapApiKey || window.MapApiKey || decryptedMapKey || decryptedKey, // Use unencrypted map API key first, then fallback to place API key
        libraries: 'places,drawing',
           v: '3.64',
    },
})
setGmapApiLoader(app.$gmapApiPromiseLazy);
// Templates still use the vue2-google-maps tag names; the community fork registers GMap* names.
app.component('GmapMap', GMapMap);
app.component('GmapMarker', GMapMarker);
app.component('GmapInfoWindow', GMapInfoWindow);
app.component('GmapAutocomplete', GMapAutocomplete);

globals.$googleMapsKey = window.GoogleMapApiKey || window.MapApiKey || decryptedMapKey || decryptedKey;
globals.$appName = window.appName;
globals.$appLogo = window.appLogo;
globals.$appDarkLogo = window.appDarkLogo;
globals.$panelLoginBackgroundImg = window.panelLoginBackgroundImg;
globals.$currency = window.currency;
globals.$decimalPoint = window.decimalPoint ?? 2;
globals.$formatAmount = function (value) {
    return Number(value ?? 0).toFixed(globals.$decimalPoint);
};
globals.$supportEmail = window.supportEmail;
globals.$supportNumber = window.supportNumber;
globals.$isDemo = window.isDemo;
globals.$currentVersion = window.currentVersion;
globals.$deliveryBoyBonusSettings = window.deliveryBoyBonusSettings;

globals.$websiteUrl = window.websiteUrl;
globals.$copyrightDetails = window.copyrightDetails;
globals.$placeholderImage = window.placeholderImage || (window.baseUrl + '/storage/front_end/placeholder_image/1750673833_83128.jpeg');

globals.$getImageUrl = function (imageUrl) {
    if (imageUrl && typeof imageUrl === 'string' && imageUrl.trim() !== '') {
        return imageUrl;
    }
    return globals.$placeholderImage;
};

// Global image error handler: automatically fallback to settings placeholder image if any image fails to load
window.addEventListener('error', function (e) {
    if (e.target && e.target.tagName === 'IMG' && globals.$placeholderImage) {
        if (e.target.src !== globals.$placeholderImage && !e.target.dataset.fallbackApplied) {
            e.target.dataset.fallbackApplied = 'true';
            e.target.src = globals.$placeholderImage;
        }
    }
}, true);



globals.$mobileWidth = 991;
globals.$currentWidth = window.innerWidth;
globals.$currentHeight = window.innerHeight;

globals.$setWindowSize = function () {
    if (typeof (window.innerWidth) == 'number') {
        globals.$currentWidth = window.innerWidth;
        globals.$currentHeight = window.innerHeight;
    } else {
        if (document.documentElement && (document.documentElement.clientWidth || document.documentElement.clientHeight)) {
            globals.$currentWidth = document.documentElement.clientWidth;
            globals.$currentHeight = document.documentElement.clientHeight;
        } else {
            if (document.body && (document.body.clientWidth || document.body.clientHeight)) {
                globals.$currentWidth = document.body.clientWidth;
                globals.$currentHeight = document.body.clientHeight;
            }
        }
    }
}
globals.$setWindowSize();
window.addEventListener('resize', globals.$setWindowSize);
window.addEventListener('DOMContentLoaded', globals.$setWindowSize);

window.Swal = Swal;
window.moment = moment;
window.toastr = toastr;


app.mixin(Permissions);


// vue3-select2-component's watchers call into its jQuery Select2 instance, which only exists once mounted;
// options/modelValue can change before that (e.g. inside a modal tab that has not rendered yet).
['setOption', 'setValue'].forEach((method) => {
    const original = Select2.methods[method];
    Select2.methods[method] = function (...args) {
        if (!this.select2) {
            return;
        }
        return original.apply(this, args);
    };
});

// bootstrap-vue-next components, registered globally like BootstrapVue was.
Object.entries(BvnComponents).forEach(([name, component]) => {
    if (/^B[A-Z]/.test(name) && component && typeof component === 'object') {
        app.component(name, component);
    }
});
// <b-table> keeps BootstrapVue's sort-by/sort-desc interface (see BTableCompat).
app.component('BTable', BTableCompat);
app.component('BTabs', BTabsCompat);
app.directive('b-tooltip', vBTooltip);
app.directive('b-toggle', vBToggle);
const bootstrapVueNext = createBootstrap({
    components: {
        // Every v-b-tooltip opens above its element and is positioned against the viewport, so a
        // tooltip is never clipped/flipped by the table wrapper and drawn over the button it describes.
        BTooltip: {
            placement: 'top',
            boundary: 'viewport',
        },
        // Every pager shows first / last page buttons; <app-pagination> draws all four as icons.
        BPagination: {
            noGotoEndButtons: false,
        },
        // Sortable column headers: BootstrapVueNext's built-in hints are English only. window.__ is
        // defined further down, so read the same localStorage dictionary directly here.
        BTable: (() => {
            let dict = {};
            try { dict = JSON.parse(localStorage.getItem('language') || '{}') || {}; } catch (e) { dict = {}; }
            const t = (key, fallback) => dict[key] || fallback;
            return {
                labelSortAsc: t('click_to_sort_ascending', 'Click to sort ascending'),
                labelSortDesc: t('click_to_sort_descending', 'Click to sort descending'),
                labelSortClear: t('click_to_clear_sorting', 'Click to clear sorting'),
            };
        })(),
    },
});
// v-clipboard: copy the bound text (or the result of a bound function) when the element is clicked.
app.directive('clipboard', {
    mounted(el, binding) {
        el._clipboardValue = binding.value;
        el._clipboardCopy = () => {
            const value = typeof el._clipboardValue === 'function' ? el._clipboardValue() : el._clipboardValue;
            const text = value == null ? '' : String(value);
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text);
                return;
            }
            // Plain-http pages have no Clipboard API.
            const area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            document.body.removeChild(area);
        };
        el.addEventListener('click', el._clipboardCopy);
    },
    updated(el, binding) {
        el._clipboardValue = binding.value;
    },
    unmounted(el) {
        el.removeEventListener('click', el._clipboardCopy);
    },
});

app.component('Select2', Select2);

// Select2's dropdown only repositions on the window's own scroll event, not on scroll from a
// nested container (e.g. a horizontally-scrollable table wrapper). Scrolling one of those left
// the dropdown visually stuck at its stale position, overlapping the sidebar. Rather than patch
// every Select2 usage, close any open dropdown on ANY scroll, anywhere - the capturing phase
// catches scroll events fired on descendants too, since scroll doesn't bubble on its own.
document.addEventListener('scroll', function (event) {
    const openContainer = document.querySelector('.select2-container--open');
    if (!openContainer) return;
    // A scroll inside the dropdown's own results list should stay open - only close on scroll
    // from elsewhere on the page. When dropdownParent is set (e.g. inside a modal), the floating
    // .select2-dropdown panel is appended there instead of nesting inside .select2-container, so
    // it must be checked separately - otherwise every scroll of the results list itself, which
    // never bubbles as a "scroll" the container contains, was mistaken for an outside scroll.
    const openDropdown = document.querySelector('.select2-dropdown');
    if (openContainer.contains(event.target) || (openDropdown && openDropdown.contains(event.target))) return;
    document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
}, true);

globals.$baseUrl = window.baseUrl;
globals.$apiUrl = window.baseUrl + '/api';
globals.$sellerApiUrl = window.baseUrl + '/api/seller';
globals.$deliveryBoyApiUrl = window.baseUrl + '/api/delivery_boy';
globals.$storageUrl = window.baseUrl + '/storage/';

// Paint the panel with the active module's Theme Settings palette.
loadTheme(window.baseUrl);
globals.$themeColor = themeColor;
globals.$themeChartColors = themeChartColors;
// TinyMCE editors follow the light / dark theme.
installEditorTheme();


//Role
globals.$roleSuperAdmin = "Super Admin";
globals.$roleSeller = "Seller";
globals.$roleDeliveryBoy = "Delivery Boy";
globals.$roleName = "Super Admin";


//order_status_lists
globals.$pending = "Payment Pending";
globals.$received = "Received";
globals.$processed = "Processed";
globals.$shipped = "Shipped";
globals.$outForDelivery = "Out For Delivery";
globals.$delivered = "Delivered";
globals.$cancelled = "Cancelled";
globals.$returned = "Returned";


// Rich-text editor (TinyMCE) settings live in utils/editorConfig.js; use <rich-editor>. These
// globals stay for any page or plugin that still reads them.
globals.$editorPlugins = EDITOR_PLUGINS;
globals.$editorToolbar = EDITOR_TOOLBAR;
globals.$editorFont_size_formats = EDITOR_FONT_SIZES;
globals.$tinymceImageUploadOptions = function () {
    return editorUploadOptions(this.$apiUrl);
};

globals.$swal = window.Swal;

// One confirm dialog for delete / status changes: this.$confirmAction(text?) → Promise<boolean>.
globals.$confirmAction = function (text, opts = {}) {
    return window.Swal.fire({
        title: opts.title || __('are_you_sure'),
        text: text || __('you_want_be_able_to_revert_this'),
        icon: opts.icon || 'warning',
        showCancelButton: true,
        confirmButtonText: opts.confirmText || __('yes'),
        cancelButtonText: opts.cancelText || __('cancel'),
    }).then(r => !!(r.value || r.isConfirmed));
};

globals.$logo = '';

var lang = localStorage.getItem("language");

lang = JSON.parse(lang);
globals.$perPage = 10;
globals.$pageOptions = [2, 5, 10, 20, 50, {
    value: 100,
    text: '100'
}];



// __(key)                     -> translation, or the key itself when it is missing
// __(key, 'English fallback') -> translation, or the fallback when it is missing
// __(key, { size: '2 MB' })   -> translation with :size replaced
// The language JSON is parsed once and reused; it is parsed again only when the stored text changes (language switch).
var transRaw = null;
var transLang = null;
var transReady = false;
window.trans = window.__ = function (string, extra) {

    var raw = localStorage.getItem("language");
    if (!transReady || raw !== transRaw) {
        transLang = JSON.parse(raw);
        transRaw = raw;
        transReady = true;
    }
    var lang = transLang;

    window.i18n = lang;

    var value = _.get(lang, string);
    if (!value) {
        value = typeof extra === 'string' && extra !== '' ? extra : string;
    }
    if (extra && typeof extra === 'object' && typeof value === 'string') {
        Object.keys(extra).forEach(function (k) {
            value = value.split(':' + k).join(extra[k]);
        });
    }
    return value;
};



globals.trans = window.trans;
globals.__ = window.__;

// Use translated message for HTML5 required-field validation (same pattern as show_a_lot: lang from localStorage).
document.addEventListener('invalid', function (e) {
    if (e.target.validity && e.target.validity.valueMissing && e.target.hasAttribute('required')) {
        var lang = null;
        try {
            var stored = window.localStorage.getItem('language');
            if (stored) lang = JSON.parse(stored);
        } catch (err) { }
        var msg = (lang && lang.please_fill_out_this_field) ? lang.please_fill_out_this_field : 'Please fill out this field.';
        e.target.setCustomValidity(msg);
    }
}, true);
document.addEventListener('input', function (e) {
    if (e.target.hasAttribute('required')) {
        e.target.setCustomValidity('');
    }
});
document.addEventListener('change', function (e) {
    if (e.target.hasAttribute('required') && e.target.validity.valid) {
        e.target.setCustomValidity('');
    }
});

// App-wide event bus. Vue 3 removed instance $on/$off, so this keeps the Vue 2 bus API
// ($on, $off with or without a handler, $emit with any number of arguments).
const eventBusListeners = new Map();
globals.$eventBus = {
    $on(event, handler) {
        if (!eventBusListeners.has(event)) {
            eventBusListeners.set(event, new Set());
        }
        eventBusListeners.get(event).add(handler);
    },
    $off(event, handler) {
        if (!handler) {
            eventBusListeners.delete(event);
        } else if (eventBusListeners.has(event)) {
            eventBusListeners.get(event).delete(handler);
        }
    },
    $emit(event, ...args) {
        [...(eventBusListeners.get(event) || [])].forEach((handler) => handler(...args));
    },
};

globals.updateLogo = function (logo) {
    globals.$logo = logo;
    window.localStorage.setItem('logo', logo);
};

globals.isImage = function (url) {
    // Ignore the query string: signed document links end in ".jpg?expires=...&signature=..."
    return /\.(jpg|jpeg|png|webp|avif|gif|svg)$/i.test(String(url || '').split('?')[0]);
};

globals.$dragoverFile = function (event) {
    event.preventDefault();
    // Add some visual fluff to show the user can drop its files
    if (!event.currentTarget.classList.contains('bg-green-300')) {
        event.currentTarget.classList.remove('bg-gray-100');
        event.currentTarget.classList.add('bg-green-300');
    }
};
globals.$dragleaveFile = function (event) {
    // Clean up
    event.currentTarget.classList.add('bg-gray-100');
    event.currentTarget.classList.remove('bg-green-300');
};



globals.formattedName = function (name) {
    var newName = name.replace(/_/g, ' ');
    newName = newName.toLowerCase().replace(/(?<= )[^\s]|^./g, a => a.toUpperCase())
    return newName;
};


// vue-toast-notification 3 has no Vue 2 plugin install; one shared instance serves showMessage() and $toast.
const toast = useToast();
// Demo mode: refused saves show one clear notice instead of an error (see utils/demoMode.js).
installDemoMode({ axios: window.axios, Swal: window.Swal, toast });
installLanguageCount(window.axios);
// Media uploads waiting from before a refresh continue in the background; a notice says when they finish.
onMediaQueueDone(q => {
    const t = (k, f) => { const v = window.__ ? window.__(k) : k; return v && v !== k ? v : f; };
    const msg = t('media_queue_done', ':uploaded images uploaded').replace(':uploaded', q.uploaded)
        + (q.failed ? ' · ' + t('media_queue_done_failed', ':failed failed').replace(':failed', q.failed) : '');
    toast.open({ type: q.failed ? 'warning' : 'success', message: msg, duration: 5000 });
});
restoreMediaQueue().catch(() => { /* no IndexedDB (private window): uploads still work, just not across refreshes */ });
globals.$toast = toast;
// Open tabs of the same panel follow a sign-out, module switch or theme switch made in another tab.
installTabSync(toast, globals.$eventBus);
// Paste (Ctrl/Cmd + V) files into any upload box, checked against that field's accepted types.
installPasteUpload(toast);
// Click an upload preview thumbnail to see it full size.
installUploadPreview(app); // one file preview for the whole panel ($preview, data-preview links, upload thumbnails)
installFormValidation(); // one inline validator for every form (utils/formValidation.js)

// Documents (invoice, delivery receipt, POS invoice, their previews) are generated in the panel's language so RTL
// languages print mirrored. Only these calls send Content-Language: on other panel APIs that header switches the
// answer to one language, which would break forms that edit every language at once.
window.axios.interceptors.request.use((config) => {
    const url = String(config.url || '');
    if (/(invoice_download|delivery_receipt_download|\/orders\/invoice\b|invoice_settings[^?]*\/preview|\/pos\/invoice_link\/|thermal-print)/.test(url)) {
        config.headers = config.headers || {};
        if (!config.headers['Content-Language']) {
            try { config.headers['Content-Language'] = localStorage.getItem('lang') || 'en'; } catch (e) { config.headers['Content-Language'] = 'en'; }
        }
    }
    return config;
});

// Tells the server which login this tab shows, so an "Unauthorized access!" log line can say whether the browser has
// signed in as someone else since (one login cookie is shared by all tabs). Own API calls only.
window.axios.interceptors.request.use((config) => {
    const url = String(config.url || '');
    const own = url.startsWith('/') && !url.startsWith('//') || url.startsWith(window.location.origin);
    if (own && Auth.user && Auth.user.id) {
        config.headers = config.headers || {};
        config.headers['X-Panel-User'] = Auth.user.id;
    }
    return config;
});

// The login cookie / token is gone or expired but the panel still holds the saved user, so every call answers 401 and
// the page shows "Request failed with status code 401" over a half-empty screen. Sign out locally and go to the
// right login page once (remembering this page), instead of leaving the person stuck.
let sessionEnded = false;
window.axios.interceptors.response.use((response) => response, (error) => {
    const status = error && error.response && error.response.status;
    const url = String((error && error.config && error.config.url) || '');
    if (status === 401 && !sessionEnded && Auth.check() && !/(login|logout|register|forgot|reset_password|verify|otp)/i.test(url)) {
        sessionEnded = true;
        try {
            rememberIntended(window.location.pathname + window.location.search);
            const path = window.location.pathname;
            window.localStorage.removeItem('token');
            window.localStorage.removeItem('user');
            window.localStorage.removeItem('loginCheck');
            window.location.replace(loginPathFor(path));
        } catch (e) { /* fall through: the original error is still rejected below */ }
    }
    return Promise.reject(error);
});

globals.showMessage = function (variant, message) {
    toast.open({
        type: variant,
        message: message,
    });
};

globals.showSuccess = function (message) {
    this.$swal.fire({
        title: __('success'),
        text: message,
        icon: 'success',
        confirmButtonText: __('ok'),
    });
};

// The refusal interceptor in utils/formValidation.js already shows the server's real message (and marks the error
// fvShown / window.__fvLastShown). Many forms' .catch then call showError with the error object or a generic
// "Something went wrong", and that second dialog replaced the real one. Skip those: the error object marked fvShown,
// and, within 1.5 s of that message, the same text again or a generic text. Any other message is still shown.
function isFvDuplicate(error_message) {
    if (error_message && typeof error_message === 'object') {
        if (error_message.fvShown) return true;
        error_message = error_message.message;
    }
    const last = window.__fvLastShown;
    if (!last || Date.now() - last.at > 1500) return false;
    const text = String(error_message == null ? '' : error_message).trim();
    if (!text) return true;
    if (last.message && text.includes(String(last.message))) return true;
    const generic = [__('something_went_wrong'), __('error'), 'Something went wrong', 'Something went wrong!']
        .map(g => String(g || '').trim().toLowerCase()).filter(Boolean);
    const lower = text.toLowerCase();
    return generic.includes(lower) || /^something went wrong/i.test(text) || /^request failed with status code/i.test(text);
}

globals.showError = function (error_message) {
    if (isFvDuplicate(error_message)) return;
    if (error_message && typeof error_message === 'object' && 'message' in error_message) error_message = error_message.message;
    this.$swal.fire({
        title: __('error'),
        text: error_message,
        icon: 'error',
        confirmButtonText: __('ok'),
    });
};
globals.showWarning = function (error_message) {
    this.$swal.fire({
        title: __('warning'),
        text: error_message,
        icon: 'warning',
        confirmButtonText: __('ok'),
    });
};

// Money as the panel shows it: 2 decimals with separators ("1,962.30"); floating-point noise such as
// 472.0500000000001 reads 472.05. Text that is not a number (e.g. "-") is shown unchanged. Use {{ $currency }}{{ $money(x) }}.
globals.$money = function (value) {
    // bootstrap-vue-next calls a field formatter with { value, key, item }, so `formatter: (v) => window.$money(v)` works too.
    if (value && typeof value === 'object' && 'value' in value && 'key' in value) value = value.value;
    if (value === null || value === undefined || value === '') return '0.00';
    const n = typeof value === 'number' ? value : Number(String(value).replace(/,/g, ''));
    if (!Number.isFinite(n)) return value;
    return n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};
// Same helper for table column definitions: { key: 'balance', formatter: (v) => window.$money(v) }.
window.$money = globals.$money;

// Dates as the panel shows them: $date(v) "08 Dec 2026", $dateTime(v) "08 Dec 2026, 10:30 AM". Empty → "—".
// Accepts ISO / MySQL datetimes, Date objects, timestamps and the strings the APIs format with the store's date format
// (d-m-Y, m/d/Y, d M Y, M d, Y ... + time). A numeric day/month order that cannot be told apart (e.g. 05-06-2026 when the
// store format is unknown) is shown unchanged rather than guessed. Also usable as a field formatter:
// formatter: (v) => window.$dateTime(v).
const PANEL_TIME_INPUTS = ['', ' HH:mm', ' HH:mm:ss', ' hh:mm A', ' hh:mm a', ' hh:mm:ss A', ' h:mm A'];
const PANEL_DATE_UNAMBIGUOUS = ['YYYY-MM-DD', 'YYYY/MM/DD', 'DD MMM YYYY', 'D MMM YYYY', 'DD MMM YYYY,', 'MMM DD, YYYY', 'MMM D, YYYY'];
const panelInputs = (dates) => dates.flatMap(d => PANEL_TIME_INPUTS.map(t => d + t));
function panelDate(value, format) {
    if (value && typeof value === 'object' && !(value instanceof Date) && 'value' in value && 'key' in value) value = value.value;
    if (value === null || value === undefined || value === '' || String(value).startsWith('0000-00-00')) return '—';
    if (value instanceof Date || typeof value === 'number') {
        const d = moment(value);
        return d.isValid() ? d.format(format) : String(value);
    }
    const text = String(value).trim();
    let m = moment(text, moment.ISO_8601, true);
    if (!m.isValid()) m = moment(text, panelInputs(PANEL_DATE_UNAMBIGUOUS), 'en', true);
    if (!m.isValid()) {
        // 05-06-2026 / 05/06/2026: day first or month first? Only when one part is over 12.
        const parts = text.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})/);
        if (parts) {
            const a = Number(parts[1]);
            const b = Number(parts[2]);
            const sep = text.charAt(parts[1].length);
            const order = a > 12 ? 'DD' + sep + 'MM' : (b > 12 ? 'MM' + sep + 'DD' : null);
            if (order) m = moment(text, panelInputs([order + sep + 'YYYY']), 'en', true);
        }
    }
    return m && m.isValid() ? m.format(format) : text;
}
globals.$date = (value) => panelDate(value, 'DD MMM YYYY');
globals.$dateTime = (value) => panelDate(value, 'DD MMM YYYY, hh:mm A');
window.$date = globals.$date;
window.$dateTime = globals.$dateTime;

// Vue 3 has no filters; templates call $filters.emailMask(...) / $filters.mobileMask(...).
globals.$filters = {
    emailMask(value) {
        if (globals.$isDemo === 0 || globals.$isDemo === "0") return value;
        if (!value) return '';
        const [username, domain] = value.split('@');
        let first = username.substring(0, 2);
        let last = username.slice(-2);
        let center = username.slice(2, -2);
        let maskedCenter = center.replace(/./g, '*');
        const maskedUsername = first + maskedCenter + last;
        return `${maskedUsername}@${domain}`;
    },
    mobileMask(value) {
        if (globals.$isDemo === 0 || globals.$isDemo === "0") return value;
        if (!value) return '';
        let first = value.substring(0, 2);
        let last = value.slice(-3);
        let center = value.slice(2, -3);
        const maskedCenter = center.replace(/./g, '*');
        return `${first}${maskedCenter}${last}`;
    },
};


app.use(router);
app.use(bootstrapVueNext);
app.mount('#app');
