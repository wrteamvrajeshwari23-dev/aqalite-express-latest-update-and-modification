<template>
    <!-- Create / re-configure a home page for the CURRENT module (the X-Module-Id header
         scopes every request). Step 1 decides the structure: one home page for the whole
         module, or one design per category tab. -->
    <b-modal :model-value="true" size="lg" centered no-close-on-backdrop
        :title="isEdit ? __('edit_home_page_setup') : __('create_home_page')"
        @hide="$emit('close')">

        <!-- progress -->
        <div class="hb-wz-steps mb-4">
            <button v-for="(st, i) in steps" :key="st.key" type="button" class="hb-wz-step"
                :class="{ active: i === stepIndex, done: i < stepIndex, clickable: canJumpTo(i) }"
                :disabled="!canJumpTo(i)" @click="jumpTo(i)">
                <span class="hb-wz-dot">
                    <Check v-if="i < stepIndex" :size="13" />
                    <template v-else>{{ i + 1 }}</template>
                </span>
                <span class="hb-wz-label">{{ st.label }}</span>
            </button>
        </div>

        <!-- STEP: home page type -->
        <div v-if="step === 'type'">
            <h6 class="fw-bold mb-1">{{ __('how_should_this_home_page_work') }}</h6>
            <p class="text-muted small mb-3">{{ __('home_type_step_hint') }}<span v-if="moduleName"> — <strong>{{ moduleName }}</strong></span></p>
            <div class="row g-3">
                <div class="col-md-6">
                    <button type="button" class="hb-wz-choice" :class="{ selected: form.home_type === 'module' }"
                        @click="setType('module')">
                        <span class="hb-wz-choice-icon"><LayoutTemplate :size="22" /></span>
                        <span class="hb-wz-choice-title">{{ __('module_based_home_page') }}</span>
                        <span class="hb-wz-choice-text">{{ __('module_based_home_page_hint') }}</span>
                        <span class="hb-wz-wire">
                            <i class="bar"></i><i class="row3"><b></b><b></b><b></b></i><i class="bar thin"></i>
                        </span>
                    </button>
                </div>
                <div class="col-md-6">
                    <button type="button" class="hb-wz-choice" :class="{ selected: form.home_type === 'category' }"
                        @click="setType('category')">
                        <span class="hb-wz-choice-icon"><FolderTree :size="22" /></span>
                        <span class="hb-wz-choice-title">{{ __('category_wise_home_page') }}</span>
                        <span class="hb-wz-choice-text">{{ __('category_wise_home_page_hint') }}</span>
                        <span class="hb-wz-wire">
                            <i class="tabs"><b></b><b class="on"></b><b></b><b></b></i><i class="bar"></i><i class="row3"><b></b><b></b><b></b></i>
                        </span>
                    </button>
                </div>
            </div>
            <div v-if="typeChanged" class="alert alert-warning small mt-3 mb-0 d-flex gap-2 align-items-start">
                <AlertTriangle :size="16" class="flex-none mt-1" />
                <span>{{ __('changing_home_type_resets_layout') }}</span>
            </div>
        </div>

        <!-- STEP: categories (category wise only) -->
        <div v-else-if="step === 'categories'">
            <h6 class="fw-bold mb-1">{{ __('choose_category_tabs') }}</h6>
            <p class="text-muted small mb-3">{{ __('choose_category_tabs_hint') }}</p>

            <div v-if="loadingCategories" class="text-center py-4"><b-spinner small></b-spinner></div>
            <template v-else>
                <div class="d-flex align-items-center mb-2">
                    <strong class="small">{{ __('categories') }}</strong>
                    <button type="button" class="btn btn-link btn-sm ms-auto p-0" @click="toggleAll">
                        {{ allSelected ? __('clear_all') : __('select_all') }}
                    </button>
                </div>
                <div class="hb-wz-cats">
                    <label v-for="c in topCategories" :key="c.id" class="hb-wz-cat"
                        :class="{ on: form.category_ids.includes(Number(c.id)) }">
                        <input type="checkbox" class="form-check-input m-0" :value="Number(c.id)" v-model="form.category_ids">
                        <img v-if="c.image_url" :src="c.image_url" alt="">
                        <span class="text-truncate">{{ c.name }}</span>
                    </label>
                    <p v-if="!topCategories.length" class="text-muted small mb-0">{{ __('no_categories_found') }}</p>
                </div>

                <div class="d-flex align-items-center mt-4 mb-2">
                    <strong class="small">{{ __('custom_tabs') }}</strong>
                    <small class="text-muted ms-2">{{ __('custom_tabs_hint') }}</small>
                </div>
                <div v-for="t in form.custom_tabs" :key="t.key" class="hb-wz-custom">
                    <img v-if="t.icon_url" :src="resolveImageUrl(t.icon_url)" class="hb-wz-custom-icon" alt="">
                    <span class="flex-grow-1 text-truncate">{{ nameOf(t) || __('custom_category') }}</span>
                    <button type="button" class="btn btn-xs p-1" @click="editCustom(t)"><Pen :size="14" /></button>
                    <button type="button" class="btn btn-xs p-1 text-danger" @click="removeCustom(t.key)"><Trash2 :size="14" /></button>
                </div>
                <div v-if="customDraft" class="hb-wz-custom-editor">
                    <div v-for="lang in languages" :key="'cn-' + lang.id" class="mb-2">
                        <label class="form-label small mb-1">
                            {{ __('category_name') }} <span class="text-muted">({{ lang.name }})</span>
                            <span v-if="lang.is_default" class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control form-control-sm" v-model="customDraft.name[lang.id]">
                    </div>
                    <HbImageUpload :label="__('category_icon')" :model-value="customDraft.icon_url"
                        @update:model-value="customDraft.icon_url = $event" />
                    <div class="d-flex gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-primary" @click="saveCustom">{{ __('save') }}</button>
                        <button type="button" class="btn btn-sm btn-light" @click="customDraft = null">{{ __('cancel') }}</button>
                    </div>
                </div>
                <button v-else type="button" class="btn btn-sm btn-outline-primary mt-1" @click="newCustom">
                    <Plus :size="14" /> {{ __('add_custom_tab') }}
                </button>
            </template>
        </div>

        <!-- STEP: name -->
        <div v-else-if="step === 'name'">
            <h6 class="fw-bold mb-1">{{ __('name_your_home_page') }}</h6>
            <p class="text-muted small mb-3">{{ __('name_your_home_page_hint') }}</p>
            <label class="form-label small fw-semibold" for="hb_wz_name">{{ __('name') }} <span class="text-danger">*</span></label>
            <input id="hb_wz_name" type="text" class="form-control" v-model="form.name" maxlength="191"
                :placeholder="__('home_page_name_placeholder')" @keyup.enter="next">

            <div class="hb-wz-summary mt-3">
                <div><span class="text-muted">{{ __('module') }}:</span> <strong>{{ moduleName || '—' }}</strong></div>
                <div><span class="text-muted">{{ __('type') }}:</span>
                    <strong>{{ form.home_type === 'category' ? __('category_wise_home_page') : __('module_based_home_page') }}</strong></div>
                <div v-if="form.home_type === 'category'"><span class="text-muted">{{ __('tabs') }}:</span>
                    <strong>{{ form.category_ids.length + form.custom_tabs.length }}</strong></div>
            </div>
            <p v-if="!isEdit" class="text-muted small mt-3 mb-0">{{ __('new_home_page_starts_as_draft') }}</p>
        </div>

        <p v-if="error" class="text-danger small mt-3 mb-0">{{ error }}</p>

        <template #footer>
            <button type="button" class="btn btn-light" @click="stepIndex === 0 ? $emit('close') : back()">
                {{ stepIndex === 0 ? __('cancel') : __('back') }}
            </button>
            <button type="button" class="btn btn-primary" @click="next">
                {{ isLast ? (isEdit ? __('save') : __('create')) : __('next') }}
            </button>
        </template>
    </b-modal>
</template>

<script>
import axios from 'axios';
import HbImageUpload from './HbImageUpload.vue';
import { emptyConfig, genId, loadPickerData, resolveImageUrl } from '../homeBuilderHelpers.js';
import { Check, LayoutTemplate, FolderTree, AlertTriangle, Plus, Pen, Trash2 } from 'lucide-vue-next';

export default {
    name: 'HomeBuilderWizard',
    components: { HbImageUpload, Check, LayoutTemplate, FolderTree, AlertTriangle, Plus, Pen, Trash2 },
    props: {
        existingLayouts: { type: Array, default: () => [] },
        // Set when re-configuring an existing layout from the editor.
        initialLayout: { type: Object, default: null },
    },
    emits: ['complete', 'close'],
    data() {
        const init = this.initialLayout || {};
        const tabs = Array.isArray(init.category_tabs_draft) ? init.category_tabs_draft : [];
        return {
            stepIndex: 0,
            error: '',
            languages: [],
            categories: [],
            loadingCategories: true,
            moduleName: '',
            customDraft: null,
            form: {
                name: init.name || '',
                home_type: init.home_type === 'category' ? 'category' : 'module',
                category_ids: tabs.filter(t => t && t.kind !== 'custom').map(t => Number(t.category_id))
                    .concat(tabs.length ? [] : (init.category_ids || []).map(Number)),
                custom_tabs: JSON.parse(JSON.stringify(tabs.filter(t => t && t.kind === 'custom'))),
            },
        };
    },
    computed: {
        isEdit() { return !!(this.initialLayout && this.initialLayout.id); },
        steps() {
            const s = [{ key: 'type', label: __('home_page_type') }];
            if (this.form.home_type === 'category') s.push({ key: 'categories', label: __('category_tabs') });
            s.push({ key: 'name', label: __('name') });
            return s;
        },
        step() { return (this.steps[this.stepIndex] || this.steps[0]).key; },
        isLast() { return this.stepIndex === this.steps.length - 1; },
        typeChanged() {
            return this.isEdit && (this.initialLayout.home_type === 'category' ? 'category' : 'module') !== this.form.home_type;
        },
        topCategories() {
            return this.categories.filter(c => !Number(c.parent_id))
                .slice().sort((a, b) => (Number(a.row_order) || 0) - (Number(b.row_order) || 0));
        },
        allSelected() {
            return this.topCategories.length > 0
                && this.topCategories.every(c => this.form.category_ids.includes(Number(c.id)));
        },
        defaultLang() {
            const d = this.languages.find(l => l.is_default) || this.languages[0];
            return d ? d.id : null;
        },
    },
    created() {
        Promise.all([
            axios.get(this.$apiUrl + '/active_languages').catch(() => ({ data: { data: [] } })),
            loadPickerData(),
            axios.get(this.$apiUrl + '/modules').catch(() => ({ data: { data: [] } })),
        ]).then(([langRes, picker, moduleRes]) => {
            this.languages = langRes.data?.data || [];
            this.categories = picker.categories || [];
            const moduleId = Number(localStorage.getItem('active_module_id')) || 0;
            const mod = (moduleRes.data?.data || []).find(m => Number(m.id) === moduleId);
            this.moduleName = mod ? mod.name : '';
            // Drop selections of categories that no longer exist in this module.
            const ids = new Set(this.categories.map(c => Number(c.id)));
            this.form.category_ids = [...new Set(this.form.category_ids)].filter(id => ids.has(id));
        }).finally(() => { this.loadingCategories = false; });
    },
    methods: {
        resolveImageUrl,
        setType(type) {
            this.form.home_type = type;
            this.error = '';
        },
        validate(key) {
            if (key === 'categories' && !(this.form.category_ids.length + this.form.custom_tabs.length)) {
                return __('select_at_least_one_category_tab');
            }
            if (key === 'name' && !this.form.name.trim()) return __('please_enter_a_name');
            return '';
        },
        canJumpTo(i) {
            if (i <= this.stepIndex) return true;
            for (let k = 0; k < i; k += 1) if (this.validate(this.steps[k].key)) return false;
            return true;
        },
        jumpTo(i) {
            if (this.canJumpTo(i)) { this.stepIndex = i; this.error = ''; }
        },
        back() {
            if (this.stepIndex > 0) { this.stepIndex -= 1; this.error = ''; }
        },
        next() {
            this.error = this.validate(this.step);
            if (this.error) return;
            if (!this.isLast) { this.stepIndex += 1; return; }
            if (this.typeChanged) {
                this.$swal.fire({
                    title: __('are_you_sure'), text: __('changing_home_type_resets_layout'), icon: 'warning',
                    showCancelButton: true, confirmButtonText: __('yes_sure'), cancelButtonText: __('cancel'),
                }).then(r => { if (r.isConfirmed) this.finish(); });
                return;
            }
            this.finish();
        },
        toggleAll() {
            this.form.category_ids = this.allSelected ? [] : this.topCategories.map(c => Number(c.id));
        },
        nameOf(t) {
            const n = t.name || {};
            return n[this.defaultLang] || Object.values(n).find(v => v) || '';
        },
        newCustom() {
            this.customDraft = { key: 'custom-' + genId('cat'), kind: 'custom', name: {}, icon_url: '', active: true, _new: true };
        },
        editCustom(t) {
            this.customDraft = JSON.parse(JSON.stringify(t));
        },
        saveCustom() {
            const d = this.customDraft;
            if (!d || !String(d.name[this.defaultLang] || '').trim()) { this.showError(__('required')); return; }
            const clean = { key: d.key, kind: 'custom', name: d.name, icon_url: d.icon_url || '', active: d.active !== false };
            const i = this.form.custom_tabs.findIndex(t => t.key === d.key);
            if (i >= 0) this.form.custom_tabs.splice(i, 1, clean);
            else this.form.custom_tabs.push(clean);
            this.customDraft = null;
        },
        removeCustom(key) {
            this.form.custom_tabs = this.form.custom_tabs.filter(t => t.key !== key);
        },
        // Keep the existing tab order; new system tabs follow in category order, custom tabs last.
        buildCategoryTabs() {
            const selected = this.form.category_ids.map(Number);
            const customByKey = new Map(this.form.custom_tabs.map(t => [t.key, t]));
            const existing = (this.initialLayout && this.initialLayout.category_tabs_draft) || [];
            const tabs = [];
            const seen = new Set();
            existing.forEach((t) => {
                if (!t) return;
                if (t.kind === 'custom') {
                    if (customByKey.has(t.key)) {
                        tabs.push(JSON.parse(JSON.stringify(customByKey.get(t.key))));
                        customByKey.delete(t.key);
                    }
                    return;
                }
                const id = Number(t.category_id);
                if (selected.includes(id) && !seen.has(id)) {
                    seen.add(id);
                    tabs.push({ key: String(id), kind: 'system', category_id: id, active: t.active !== false });
                }
            });
            this.topCategories.map(c => Number(c.id)).concat(selected).forEach((id) => {
                if (!selected.includes(id) || seen.has(id)) return;
                seen.add(id);
                tabs.push({ key: String(id), kind: 'system', category_id: id, active: true });
            });
            customByKey.forEach(t => tabs.push(JSON.parse(JSON.stringify(t))));
            return tabs;
        },
        finish() {
            const payload = {
                name: this.form.name.trim(),
                home_type: this.form.home_type,
                category_ids: this.form.home_type === 'category' ? this.form.category_ids.map(Number) : [],
            };
            if (this.form.home_type === 'category') payload.category_tabs_draft = this.buildCategoryTabs();
            if (this.isEdit) {
                payload.id = this.initialLayout.id;
                // A changed structure starts from an empty canvas of the new kind.
                if (this.typeChanged) {
                    if (this.form.home_type === 'category') payload.category_layouts_draft = {};
                    else payload.draft_json = emptyConfig();
                }
            } else {
                payload.draft_json = emptyConfig();
                payload.category_layouts_draft = {};
            }
            this.$emit('complete', payload);
        },
    },
};
</script>

<style scoped>
.hb-wz-steps { display: flex; gap: .5rem; flex-wrap: wrap; }
.hb-wz-step {
    flex: 1; min-width: 120px; display: flex; align-items: center; gap: .5rem;
    border: 0; background: transparent; padding: 0; text-align: start;
    color: var(--ui-text-muted); font-size: .82rem; font-weight: 500;
}
.hb-wz-step:disabled { cursor: not-allowed; }
.hb-wz-step.clickable { cursor: pointer; }
.hb-wz-step::after {
    content: ''; flex: 1; height: 2px; border-radius: 2px; background: var(--ui-border);
}
.hb-wz-step:last-child::after { display: none; }
.hb-wz-step.done::after { background: var(--theme-primary-500); }
.hb-wz-dot {
    width: 26px; height: 26px; flex: none; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: .75rem; font-weight: 700;
    background: var(--ui-surface-muted); color: var(--ui-text-muted); border: 1px solid var(--ui-border);
}
.hb-wz-step.active { color: var(--ui-text); }
.hb-wz-step.active .hb-wz-dot { background: var(--theme-primary-500); color: #fff; border-color: var(--theme-primary-500); }
.hb-wz-step.done .hb-wz-dot { background: color-mix(in srgb, var(--theme-primary-500) 14%, transparent); color: var(--theme-primary-500); border-color: transparent; }

.hb-wz-choice {
    width: 100%; height: 100%; text-align: start; display: flex; flex-direction: column; gap: .35rem;
    padding: 1rem; border-radius: 14px; cursor: pointer;
    border: 1.5px solid var(--ui-border); background: var(--ui-surface);
    transition: border-color .15s, box-shadow .15s;
}
.hb-wz-choice:hover { border-color: color-mix(in srgb, var(--theme-primary-500) 50%, var(--ui-border)); }
.hb-wz-choice.selected {
    border-color: var(--theme-primary-500);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-primary-500) 15%, transparent);
}
.hb-wz-choice-icon {
    width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center;
    background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent); color: var(--theme-primary-500);
}
.hb-wz-choice-title { font-weight: 700; color: var(--ui-text); font-size: .95rem; }
.hb-wz-choice-text { color: var(--ui-text-muted); font-size: .8rem; line-height: 1.4; }
.hb-wz-wire {
    margin-top: .5rem; display: flex; flex-direction: column; gap: 5px; padding: 10px;
    border-radius: 10px; background: var(--ui-surface-muted); border: 1px solid var(--ui-border);
}
.hb-wz-wire i { display: flex; gap: 5px; }
.hb-wz-wire .bar { height: 22px; border-radius: 5px; background: color-mix(in srgb, var(--theme-primary-500) 30%, transparent); }
.hb-wz-wire .bar.thin { height: 10px; opacity: .6; }
.hb-wz-wire .row3 b { flex: 1; height: 26px; border-radius: 5px; background: var(--ui-border); }
.hb-wz-wire .tabs b { flex: 1; height: 10px; border-radius: 999px; background: var(--ui-border); }
.hb-wz-wire .tabs b.on { background: var(--theme-primary-500); }

.hb-wz-cats {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: .5rem;
    max-height: 280px; overflow-y: auto; padding: 2px;
}
.hb-wz-cat {
    display: flex; align-items: center; gap: .5rem; margin: 0; cursor: pointer;
    padding: .45rem .6rem; border-radius: 10px; border: 1px solid var(--ui-border);
    background: var(--ui-surface); font-size: .82rem; color: var(--ui-text); min-width: 0;
}
.hb-wz-cat.on { border-color: var(--theme-primary-500); background: color-mix(in srgb, var(--theme-primary-500) 7%, transparent); }
.hb-wz-cat img { width: 24px; height: 24px; border-radius: 6px; object-fit: cover; flex: none; }

.hb-wz-custom {
    display: flex; align-items: center; gap: .5rem; padding: .4rem .6rem; margin-bottom: .35rem;
    border: 1px solid var(--ui-border); border-radius: 10px; font-size: .85rem; color: var(--ui-text);
}
.hb-wz-custom-icon { width: 24px; height: 24px; border-radius: 6px; object-fit: cover; }
.hb-wz-custom-editor {
    border: 1px dashed var(--ui-border); border-radius: 10px; padding: .75rem; background: var(--ui-surface-muted);
}
.hb-wz-summary {
    display: flex; flex-direction: column; gap: .2rem; font-size: .85rem;
    padding: .7rem .85rem; border-radius: 10px; background: var(--ui-surface-muted); border: 1px solid var(--ui-border);
    color: var(--ui-text);
}
.flex-none { flex: none; }
</style>
