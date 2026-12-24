<template>
    <div>
        <page-header :title="tr('plugin_addons', 'Add-ons')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" spacing="mb-4" />

        <div v-if="loaded && !data.enabled" class="addon-note mb-3" role="status">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            {{ tr('addons_are_switched_off', 'Add-ons are switched off on this server (PLUGINS_ENABLED=false). Installed add-ons do not run.') }}
        </div>

        <!-- Installed -->
        <section class="mb-4">
            <h5 class="addon-heading">{{ tr('installed_addons', 'Installed add-ons') }}</h5>
            <div v-if="!loaded" class="addon-empty"><b-spinner small /> {{ __('loading') }}</div>
            <div v-else-if="!data.installed.length" class="addon-empty">{{ tr('no_addons_installed', 'No add-on is installed yet. Install one from the list below.') }}</div>
            <div class="addon-grid" v-else>
                <div v-for="p in data.installed" :key="p.slug" class="card addon-card">
                    <div class="card-body">
                        <div class="addon-top">
                            <span class="addon-icon"><i :class="iconOf(p.slug)" aria-hidden="true"></i></span>
                            <div class="addon-title">
                                <b>{{ p.name }}</b>
                                <small>v{{ p.version }}</small>
                            </div>
                            <div class="form-check form-switch m-0 ms-auto">
                                <input class="form-check-input" type="checkbox" role="switch" :id="'addon_on_' + p.slug" :checked="p.enabled"
                                    :disabled="busy === p.slug + ':toggle'" :aria-label="tr('enable', 'Enable') + ' ' + p.name"
                                    @change="toggle(p, $event.target.checked)">
                            </div>
                        </div>
                        <p class="addon-desc" v-if="p.description">{{ p.description }}</p>
                        <div class="addon-badges">
                            <span class="addon-badge" :class="p.running ? 'is-ok' : 'is-off'">
                                <i class="bi" :class="p.running ? 'bi-check-circle' : 'bi-pause-circle'" aria-hidden="true"></i>
                                {{ p.running ? tr('running', 'Running') : tr('not_running', 'Not running') }}
                            </span>
                            <span class="addon-badge" :class="p.licence_state === 'valid' ? 'is-ok' : (p.licence_state === 'invalid' ? 'is-bad' : 'is-off')">
                                <i class="bi bi-patch-check" aria-hidden="true"></i>
                                {{ licenceLabel(p.licence_state) }}
                            </span>
                        </div>
                        <dl class="addon-meta">
                            <div><dt>{{ tr('purchase_code', 'Purchase code') }}</dt><dd>•••• {{ p.purchase_code_last4 || '----' }}</dd></div>
                            <div v-if="p.licence_checked_at"><dt>{{ tr('last_checked', 'Last checked') }}</dt><dd>{{ fmtDate(p.licence_checked_at) }}</dd></div>
                        </dl>
                        <div v-if="p.problem && p.enabled" class="addon-alert">
                            <i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ __(p.problem) }}
                            <span v-if="p.licence_state === 'invalid' && p.licence_message"> ({{ p.licence_message }})</span>
                        </div>
                        <form v-if="relicense === p.slug" class="addon-relicense" @submit.prevent="checkLicence(p, newCode)">
                            <input v-model.trim="newCode" class="form-control form-control-sm" autocomplete="off" maxlength="191"
                                :placeholder="tr('enter_the_purchase_code', 'Enter the purchase code')" :aria-label="tr('purchase_code', 'Purchase code')">
                            <button type="submit" class="btn btn-sm btn-primary" :disabled="!newCode || busy === p.slug + ':licence'">{{ __('save') }}</button>
                            <button type="button" class="btn btn-sm btn-light" @click="relicense = ''">{{ __('cancel') }}</button>
                        </form>
                    </div>
                    <div class="card-footer addon-actions">
                        <router-link v-if="p.has_settings" :to="p.slug === 'shiprocket' ? '/store_settings?section=seller_setting' : '/plugins/' + p.slug" class="btn btn-sm btn-primary">
                            <i class="bi bi-gear me-1" aria-hidden="true"></i>{{ __('settings') }}
                        </router-link>
                        <button type="button" class="btn btn-sm btn-light" :disabled="busy === p.slug + ':licence'" @click="checkLicence(p)">
                            <b-spinner v-if="busy === p.slug + ':licence'" small /> {{ tr('check_licence', 'Check licence') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-light" @click="relicense = relicense === p.slug ? '' : p.slug; newCode = ''">
                            {{ tr('change_purchase_code', 'Change purchase code') }}
                        </button>
                        <button v-if="data.is_super_admin" type="button" class="btn btn-sm btn-light" @click="openInstall(p.slug)">
                            {{ tr('upload_update', 'Upload update') }}
                        </button>
                        <button v-if="data.is_super_admin" type="button" class="btn btn-sm btn-outline-danger ms-auto" :disabled="busy === p.slug + ':uninstall'" @click="uninstall(p)">
                            {{ tr('uninstall', 'Uninstall') }}
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Available -->
        <section>
            <h5 class="addon-heading">{{ tr('available_addons', 'Available add-ons') }}
                <small v-if="loaded && data.available.source === 'built_in'" class="addon-src">{{ tr('addon_catalog_offline', 'Could not reach the add-on store; showing the built-in list.') }}</small>
            </h5>
            <div class="addon-grid" v-if="loaded">
                <div v-for="a in data.available.plugins" :key="a.slug" class="card addon-card">
                    <div class="card-body">
                        <div class="addon-top">
                            <span class="addon-icon"><i :class="a.icon || 'fas fa-puzzle-piece'" aria-hidden="true"></i></span>
                            <div class="addon-title"><b>{{ a.name }}</b><small v-if="a.tagline">{{ a.tagline }}</small></div>
                            <span v-if="a.is_installed" class="addon-badge is-ok ms-auto">{{ tr('installed', 'Installed') }}</span>
                        </div>
                        <p class="addon-desc" v-if="a.description">{{ a.description }}</p>
                        <ul class="addon-points" v-if="a.highlights && a.highlights.length">
                            <li v-for="h in a.highlights" :key="h"><i class="bi bi-check2" aria-hidden="true"></i>{{ h }}</li>
                        </ul>
                    </div>
                    <div class="card-footer addon-actions">
                        <a v-if="a.buy_url && !a.is_installed" :href="a.buy_url" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light">
                            <i class="bi bi-bag me-1" aria-hidden="true"></i>{{ tr('buy_now', 'Buy now') }}
                        </a>
                        <button v-if="data.is_super_admin" type="button" class="btn btn-sm btn-primary ms-auto" @click="openInstall(a.slug)">
                            <i class="bi bi-upload me-1" aria-hidden="true"></i>{{ a.is_installed ? tr('upload_update', 'Upload update') : tr('install', 'Install') }}
                        </button>
                    </div>
                </div>
                <div v-if="!data.available.plugins.length" class="addon-empty">{{ tr('no_addons_available', 'No add-ons are available for this product yet.') }}</div>
            </div>
            <p v-if="loaded && !data.is_super_admin" class="text-muted small mt-2">{{ tr('only_super_admin_installs_addons', 'Only the Super Admin can install, update or remove add-ons.') }}</p>
        </section>

        <!-- Install / update -->
        <b-modal v-model="installOpen" :title="tr('install_addon', 'Install add-on')" no-footer centered>
            <form @submit.prevent="install">
                <p class="text-muted small">{{ tr('install_addon_help', 'Upload the add-on zip you downloaded after buying it, and enter its purchase code. The code is checked with WRTeam and bound to this domain before anything is installed.') }}</p>
                <div class="mb-3">
                    <label class="form-label" for="addon_code">{{ tr('purchase_code', 'Purchase code') }}</label>
                    <input id="addon_code" v-model.trim="form.code" class="form-control" autocomplete="off" maxlength="191" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="addon_zip">{{ tr('addon_zip_file', 'Add-on file (.zip)') }}</label>
                    <input id="addon_zip" ref="zip" type="file" accept=".zip,application/zip" class="form-control" required @change="pickFile">
                    <small class="text-muted">{{ tr('addon_zip_hint', 'For example emarket-shiprocket-1.0.0.zip. Upload the add-on zip itself, not the whole download.') }}</small>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-light" @click="installOpen = false">{{ __('cancel') }}</button>
                    <button type="submit" class="btn btn-primary" :disabled="installing || !form.file || !form.code">
                        <b-spinner v-if="installing" small /> {{ tr('install', 'Install') }}
                    </button>
                </div>
            </form>
        </b-modal>
    </div>
</template>

<script>
import axios from 'axios';

/**
 * Settings > Add-ons: installed add-ons (on / off, licence, settings, update, uninstall) and the add-ons available to
 * this product (WRTeam catalog). Install = the add-on zip + its purchase code (checked on the server).
 */
export default {
    data() {
        return {
            loaded: false, busy: '', installOpen: false, installing: false, relicense: '', newCode: '',
            data: { enabled: true, installed: [], available: { plugins: [], source: 'validator' }, max_zip_kb: 102400, is_super_admin: false },
            form: { code: '', file: null, slug: '' },
        };
    },
    created() { this.load(); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        iconOf(slug) {
            const a = (this.data.available.plugins || []).find(x => x.slug === slug);
            return (a && a.icon) || 'fas fa-puzzle-piece';
        },
        licenceLabel(state) {
            if (state === 'valid') return this.tr('licence_valid', 'Licence valid');
            if (state === 'invalid') return this.tr('licence_invalid', 'Licence not valid');
            return this.tr('licence_unverified', 'Licence not checked');
        },
        fmtDate(iso) {
            try { return new Date(iso).toLocaleString(); } catch (e) { return iso; }
        },
        apply(res) {
            const d = res && res.data;
            if (d && d.data && d.data.installed) this.data = d.data;
        },
        load() {
            axios.get(this.$apiUrl + '/plugins').then(r => {
                if (r.data.status === 1) this.data = r.data.data; else this.showError(r.data.message);
            }).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.loaded = true; });
        },
        post(url, body, busyKey) {
            this.busy = busyKey;
            return axios.post(this.$apiUrl + url, body).then(r => {
                this.apply(r);
                if (r.data.status === 1) this.showMessage('success', r.data.message); else this.showError(r.data.message);
                return r.data;
            }).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.busy = ''; });
        },
        toggle(p, on) {
            this.post('/plugins/toggle', { slug: p.slug, enabled: on ? 1 : 0 }, p.slug + ':toggle');
        },
        checkLicence(p, code) {
            this.post('/plugins/licence', { slug: p.slug, purchase_code: code || '' }, p.slug + ':licence').then(d => {
                if (d && d.status === 1) { this.relicense = ''; this.newCode = ''; }
            });
        },
        uninstall(p) {
            this.$confirmAction(this.tr('uninstall_addon_confirm', 'Its files are removed and it stops working. Saved settings and shipments stay, so installing it again picks them up.'),
                { title: this.tr('uninstall_addon_q', 'Uninstall this add-on?'), confirmText: this.tr('uninstall', 'Uninstall') })
                .then(yes => { if (yes) this.post('/plugins/uninstall', { slug: p.slug }, p.slug + ':uninstall'); });
        },
        openInstall(slug) {
            this.form = { code: '', file: null, slug };
            this.installOpen = true;
            this.$nextTick(() => { if (this.$refs.zip) this.$refs.zip.value = ''; });
        },
        pickFile(e) {
            const file = e.target.files && e.target.files[0];
            if (!file) { this.form.file = null; return; }
            if (!/\.zip$/i.test(file.name)) {
                this.showError(this.tr('the_addon_file_must_be_a_zip', 'The add-on file must be a .zip'));
                e.target.value = ''; this.form.file = null; return;
            }
            if (file.size > this.data.max_zip_kb * 1024) {
                this.showError(this.tr('addon_zip_too_large', 'The file is too large.'));
                e.target.value = ''; this.form.file = null; return;
            }
            this.form.file = file;
        },
        install() {
            const fd = new FormData();
            fd.append('plugin_file', this.form.file);
            fd.append('purchase_code', this.form.code);
            if (this.form.slug) fd.append('expected_slug', this.form.slug);
            this.installing = true;
            axios.post(this.$apiUrl + '/plugins/install', fd).then(r => {
                this.apply(r);
                if (r.data.status === 1) { this.showMessage('success', r.data.message); this.installOpen = false; } else this.showError(r.data.message);
            }).catch(() => this.showError(__('something_went_wrong'))).finally(() => { this.installing = false; });
        },
    },
};
</script>

<style scoped>
.addon-heading { display: flex; align-items: baseline; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; color: var(--ui-heading); }
.addon-src { font-size: 0.8rem; font-weight: 400; color: var(--ui-text-muted); }
.addon-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; }
.addon-card { margin: 0; border: 1px solid var(--ui-border); }
.addon-card .card-footer { background: transparent; border-top: 1px solid var(--ui-border); }
.addon-top { display: flex; align-items: center; gap: 12px; }
.addon-icon { width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; background: var(--ui-primary-soft); color: var(--theme-primary-500); font-size: 1.1rem; flex: 0 0 auto; }
.addon-title { display: grid; min-width: 0; }
.addon-title b { color: var(--ui-heading); }
.addon-title small { color: var(--ui-text-muted); }
.addon-desc { margin: 10px 0 0; color: var(--ui-text-muted); font-size: 0.875rem; }
.addon-badges { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
.addon-badge { display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; border: 1px solid var(--ui-border-strong); color: var(--ui-text-muted); background: var(--ui-surface-muted); }
.addon-badge.is-ok { color: var(--theme-primary-600, var(--theme-primary-500)); border-color: var(--theme-primary-500); background: var(--ui-primary-soft); }
.addon-badge.is-bad { color: var(--theme-error-500); border-color: var(--theme-error-500); background: transparent; }
.addon-meta { display: flex; flex-wrap: wrap; gap: 4px 18px; margin: 10px 0 0; font-size: 0.8rem; }
.addon-meta div { display: flex; gap: 6px; }
.addon-meta dt { font-weight: 500; color: var(--ui-text-muted); }
.addon-meta dd { margin: 0; color: var(--ui-text); }
.addon-alert { margin-top: 10px; padding: 8px 10px; border: 1px solid var(--theme-error-500); border-radius: var(--ui-radius-sm); color: var(--theme-error-500); font-size: 0.82rem; }
.addon-relicense { display: flex; gap: 6px; margin-top: 10px; }
.addon-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.addon-points { list-style: none; padding: 0; margin: 10px 0 0; display: grid; gap: 4px; font-size: 0.85rem; color: var(--ui-text); }
.addon-points i { color: var(--theme-primary-500); margin-inline-end: 6px; }
.addon-empty, .addon-note { padding: 14px 16px; border: 1px dashed var(--ui-border-strong); border-radius: var(--ui-radius-sm); color: var(--ui-text-muted); background: var(--ui-surface); }
.addon-note { border-style: solid; }
</style>
