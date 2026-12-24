<template>
    <div class="ai-providers">
        <!-- Master switch: off hides AI everywhere (chat replies, blog writing, translations, AI prompts). -->
        <div class="ai-master">
            <div class="min-w-0">
                <h5 class="ai-title">{{ tr('ai_content_generation', 'AI content generation') }}</h5>
                <p class="ai-muted mb-0">{{ tr('ai_settings_hint', 'Pick the AI service eMarket uses for chat reply suggestions, blog writing, translations and AI prompts. Each service keeps its own key and model; one is in use at a time.') }}</p>
                <div v-if="activeProvider && activeProvider.configured" class="ai-using">
                    {{ tr('ai_using', 'Using') }} <strong>{{ providerName(activeProvider) }}</strong>
                    <span v-if="activeProvider.model" class="ai-muted"> · {{ activeProvider.model }}</span>
                </div>
            </div>
            <div class="form-check form-switch mb-0 flex-none">
                <input class="form-check-input" type="checkbox" role="switch" id="ai_enabled"
                    :checked="enabled" :disabled="readonly || toggling" @change="toggleEnabled($event)">
                <label class="form-check-label" for="ai_enabled">{{ enabled ? tr('enabled', 'Enabled') : tr('disabled', 'Disabled') }}</label>
            </div>
        </div>

        <div v-if="loading" class="text-center ai-muted py-4"><b-spinner small></b-spinner></div>

        <div v-else class="ai-provider-list">
            <div v-for="p in providers" :key="p.id" class="ai-provider" :class="{ 'is-open': openId === p.id, 'is-active': p.active }">
                <div class="ai-provider-row" role="button" tabindex="0" :aria-expanded="openId === p.id"
                    @click="toggleOpen(p)" @keydown.enter.self.prevent="toggleOpen(p)" @keydown.space.self.prevent="toggleOpen(p)">
                    <span class="ai-provider-logo">
                        <Settings2 v-if="p.id === 'custom'" :size="20" />
                        <img v-else :src="$baseUrl + '/images/ai-providers/' + p.id + '.svg'" :alt="p.name" loading="lazy">
                    </span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="ai-provider-name">{{ providerName(p) }}</div>
                        <div class="ai-muted small text-truncate">{{ providerDesc(p) }}</div>
                    </div>
                    <span v-if="p.active" class="ai-pill is-active">{{ tr('active', 'Active') }}</span>
                    <span v-else-if="p.configured" class="ai-pill">{{ tr('ai_ready', 'Ready') }}</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary ai-config-btn" @click.stop="toggleOpen(p)">
                        <SlidersHorizontal :size="14" />
                        <span class="d-none d-sm-inline">{{ p.model ? tr('ai_model', 'Model') : tr('configure', 'Configure') }}</span>
                    </button>
                    <!-- One provider is in use at a time; picking one switches from the other. -->
                    <div class="form-check form-switch mb-0" @click.stop>
                        <input class="form-check-input" type="checkbox" role="switch" :checked="p.active"
                            :disabled="readonly" :title="tr('ai_use_this_provider', 'Use this provider')"
                            :aria-label="tr('ai_use_this_provider', 'Use this provider') + ': ' + providerName(p)"
                            @change="useProvider(p, $event)">
                    </div>
                </div>

                <div v-if="openId === p.id" class="ai-provider-config">
                    <div class="row g-3">
                        <div class="col-md-6" v-if="p.base_url_editable">
                            <label class="ai-field-label" :for="'ai_base_' + p.id">{{ tr('ai_base_url', 'Base URL') }}</label>
                            <input :id="'ai_base_' + p.id" type="url" class="form-control" v-model.trim="form.base_url" :readonly="readonly"
                                placeholder="https://api.example.com/v1">
                            <small class="ai-muted">{{ tr('ai_base_url_hint', 'Any service that speaks the OpenAI API (chat/completions and models).') }}</small>
                        </div>
                        <div class="col-md-6">
                            <label class="ai-field-label" :for="'ai_key_' + p.id">
                                <span>{{ tr('api_key', 'API key') }} <small v-if="!p.key_required" class="ai-muted">({{ tr('optional', 'optional') }})</small></span>
                                <a v-if="p.key_url" :href="p.key_url" target="_blank" rel="noopener noreferrer" class="small">{{ tr('ai_get_api_key', 'Get an API key') }}</a>
                            </label>
                            <input :id="'ai_key_' + p.id" type="text" class="form-control" autocomplete="off" spellcheck="false" v-model="form.api_key"
                                :readonly="readonly" :placeholder="readonly ? tr('demo_mode', 'Demo mode') : tr('ai_paste_api_key', 'Paste the API key')"
                                @change="loadModels(true)">
                            <small class="ai-muted">{{ tr('ai_api_key_hint', 'Stored encrypted and never shown again in full. Leave it as is to keep the saved key.') }}</small>
                        </div>
                        <div class="col-md-6">
                            <label class="ai-field-label">{{ tr('ai_model', 'Model') }}</label>
                            <div class="d-flex gap-2 align-items-start">
                                <AppSelect class="flex-grow-1 min-w-0" v-model="form.model" :options="modelOptions" taggable
                                    :loading="models.loading" :placeholder="tr('select_or_type_model', 'Select or type a model')" :disabled="readonly" />
                                <button type="button" class="btn btn-outline-secondary text-nowrap d-inline-flex align-items-center gap-1"
                                    :disabled="models.loading || readonly" @click="loadModels(false)">
                                    <RefreshCw :size="15" /> <span class="d-none d-sm-inline">{{ tr('load_models', 'Load models') }}</span>
                                </button>
                            </div>
                            <small v-if="models.error" class="text-danger d-block">{{ models.error }}</small>
                            <small v-else class="ai-muted d-block">{{ tr('ai_model_hint', 'Load the models your key can use, or type a model id.') }}</small>
                        </div>
                    </div>

                    <div class="ai-config-actions">
                        <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                            :disabled="test.loading || readonly || !form.model" @click="runTest(p)">
                            <b-spinner v-if="test.loading" small></b-spinner>
                            <PlugZap v-else :size="15" /> {{ tr('test_connection', 'Test connection') }}
                        </button>
                        <span v-if="test.ok === true" class="text-success small">{{ tr('ai_connection_ok', 'Connected') }} ({{ test.model }})</span>
                        <span v-else-if="test.ok === false" class="text-danger small">{{ test.message }}</span>
                        <div class="ms-auto d-flex gap-2" v-if="canEdit && !readonly">
                            <button type="button" class="btn btn-sm btn-outline-primary" :disabled="busyId === p.id" @click="save(p, false)">
                                {{ tr('save', 'Save') }}
                            </button>
                            <button v-if="!p.active" type="button" class="btn btn-sm btn-primary" :disabled="busyId === p.id" @click="save(p, true)">
                                <b-spinner v-if="busyId === p.id" small></b-spinner> {{ tr('ai_save_and_use', 'Save and use') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Collapsed by default: a one-line total, details on demand. -->
        <div v-if="usage.length" class="mt-3">
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none d-inline-flex align-items-center gap-1"
                :aria-expanded="usageOpen" @click="usageOpen = !usageOpen">
                <ChevronDown :size="15" class="ai-usage-chevron" :class="{ 'is-open': usageOpen }" />
                {{ tr('ai_usage_last_30_days', 'AI usage, last 30 days') }}
                <span class="ai-muted">({{ usageTotal }} {{ tr('calls', 'calls') }})</span>
            </button>
            <div v-show="usageOpen" class="table-responsive mt-2">
                <table class="table table-sm small mb-0">
                    <thead><tr>
                        <th>{{ tr('feature', 'Feature') }}</th><th class="text-end">{{ tr('calls', 'Calls') }}</th>
                        <th class="text-end">{{ tr('failed', 'Failed') }}</th><th class="text-end">{{ tr('tokens', 'Tokens') }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="u in usage" :key="u.feature">
                            <td>{{ featureLabel(u.feature) }}</td>
                            <td class="text-end">{{ u.calls }}</td>
                            <td class="text-end">{{ u.failed }}</td>
                            <td class="text-end">{{ Number(u.input_tokens) + Number(u.output_tokens) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import { RefreshCw, PlugZap, ChevronDown, SlidersHorizontal, Settings2 } from 'lucide-vue-next';

/**
 * AI providers (ported from SnapBuy 1.6.0): every supported AI service in one list. Each keeps its own key, model
 * and base URL; one is in use at a time and AI can be switched off as a whole. API: api/ai_settings/*.
 * Used on Settings > AI Settings and in Store Settings > Third-party API credentials.
 */
export default {
    name: 'AiProviders',
    components: { RefreshCw, PlugZap, ChevronDown, SlidersHorizontal, Settings2 },
    props: {
        // Demo mode for anyone but the super admin: nothing can be read or changed.
        readonly: { type: Boolean, default: false },
        canEdit: { type: Boolean, default: true },
    },
    data() {
        return {
            loading: true,
            enabled: false,
            providers: [],
            openId: null,
            form: { api_key: '', model: '', base_url: '' },
            models: { list: [], loading: false, error: '' },
            test: { loading: false, ok: null, message: '', model: '' },
            busyId: null,
            toggling: false,
            usage: [],
            usageOpen: false,
        };
    },
    computed: {
        base() { return this.$apiUrl + '/ai_settings'; },
        activeProvider() { return this.providers.find(p => p.active) || null; },
        openProvider() { return this.providers.find(p => p.id === this.openId) || null; },
        // The loaded list, plus the saved model so it shows before loading.
        modelOptions() {
            const list = this.models.list.slice();
            if (this.form.model && !list.some(m => m.id === this.form.model)) list.unshift({ id: this.form.model, name: this.form.model });
            return list;
        },
        usageTotal() { return this.usage.reduce((sum, u) => sum + Number(u.calls || 0), 0); },
    },
    created() {
        this.load();
        axios.get(this.base + '/usage').then(r => { this.usage = (r.data && r.data.data) || []; }).catch(() => {});
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        // Messages from the server are lang keys or the provider's own words.
        msg(m) { return m ? this.tr(m, m) : this.tr('something_went_wrong', 'Something went wrong!'); },
        providerName(p) { return p.id === 'custom' ? this.tr('ai_provider_custom', 'Custom (OpenAI-compatible)') : p.name; },
        providerDesc(p) {
            const d = {
                openai: 'GPT models from OpenAI.',
                anthropic: 'Claude models from Anthropic.',
                gemini: 'Google Gemini models (the key eMarket used before keeps working here).',
                groq: 'Very fast open models (Llama, Qwen, ...) on Groq.',
                deepseek: 'DeepSeek chat and reasoning models.',
                xai: 'Grok models from xAI.',
                mistral: 'Mistral and Codestral models.',
                openrouter: 'Hundreds of models from many vendors with one key.',
                together: 'Open models hosted by Together AI.',
                custom: 'Any other service that speaks the OpenAI API (e.g. a self-hosted gateway).',
            };
            return this.tr('ai_provider_desc_' + p.id, d[p.id] || '');
        },
        apply(data) {
            if (!data) return;
            this.enabled = !!data.enabled;
            this.providers = data.providers || [];
        },
        load() {
            this.loading = true;
            axios.get(this.base)
                .then(r => { if (r.data.status === 1) this.apply(r.data.data); else this.showError(this.msg(r.data.message)); })
                .catch(() => this.showError(this.msg()))
                .finally(() => { this.loading = false; });
        },
        toggleOpen(p) {
            if (this.openId === p.id) { this.openId = null; return; }
            this.openId = p.id;
            this.form = { api_key: p.api_key || '', model: p.model || '', base_url: p.base_url_editable ? (p.base_url || '') : '' };
            this.models = { list: [], loading: false, error: '' };
            this.test = { loading: false, ok: null, message: '', model: '' };
            if (p.configured) this.loadModels(true);
        },
        payload(p) {
            return { provider: p.id, api_key: this.form.api_key, model: this.form.model, base_url: this.form.base_url };
        },
        // quiet: on open / key change, so a missing key shows no error.
        loadModels(quiet) {
            const p = this.openProvider;
            if (!p) return;
            if (p.key_required && !this.form.api_key) {
                if (!quiet) this.models.error = this.tr('ai_enter_key_first', 'Enter the API key first.');
                return;
            }
            this.models.loading = true;
            this.models.error = '';
            axios.post(this.base + '/models', this.payload(p))
                .then(r => {
                    if (this.openId !== p.id) return;
                    if (r.data.status === 1) {
                        this.models.list = (r.data.data || []).map(m => ({ id: m.id, name: m.name || m.id }));
                        if (!this.models.list.length && !quiet) this.models.error = this.tr('ai_no_models_found', 'No models found for this key.');
                    } else if (!quiet) {
                        this.models.error = this.msg(r.data.message);
                    }
                })
                .catch(err => { if (!quiet) this.models.error = this.msg(err && err.response && err.response.data && err.response.data.message); })
                .finally(() => { this.models.loading = false; });
        },
        runTest(p) {
            this.test = { loading: true, ok: null, message: '', model: '' };
            axios.post(this.base + '/test', this.payload(p))
                .then(r => {
                    this.test.ok = r.data.status === 1;
                    this.test.message = this.msg(r.data.message);
                    this.test.model = (r.data.data && r.data.data.model) || this.form.model;
                })
                .catch(err => { this.test.ok = false; this.test.message = this.msg(err && err.response && err.response.data && err.response.data.message); })
                .finally(() => { this.test.loading = false; });
        },
        save(p, activate) {
            this.busyId = p.id;
            const body = { ...this.payload(p), activate: activate ? 1 : 0 };
            if (!p.base_url_editable) delete body.base_url;
            axios.post(this.base + '/save', body)
                .then(r => {
                    this.apply(r.data.data);
                    if (r.data.status !== 1) { this.showError(this.msg(r.data.message)); return; }
                    this.showMessage('success', activate ? this.tr('ai_provider_activated', 'AI provider switched on.') : this.tr('ai_provider_saved', 'AI provider saved.'));
                    const fresh = this.providers.find(x => x.id === p.id);
                    if (fresh) this.form.api_key = fresh.api_key;
                })
                .catch(err => this.showError(this.msg(err && err.response && err.response.data && err.response.data.message)))
                .finally(() => { this.busyId = null; });
        },
        // Switching to a provider that is not set up opens its settings instead.
        useProvider(p, event) {
            // One provider is always in use: switching the active one off does nothing.
            if (p.active || this.busyId) { event.target.checked = p.active; return; }
            if (!p.configured) {
                event.target.checked = false;
                if (this.openId !== p.id) this.toggleOpen(p);
                this.showError(this.tr('ai_provider_not_ready', 'Add the API key and model first.'));
                return;
            }
            this.busyId = p.id;
            axios.post(this.base + '/save', { provider: p.id, activate: 1 })
                .then(r => {
                    this.apply(r.data.data);
                    if (r.data.status !== 1) { this.showError(this.msg(r.data.message)); return; }
                    this.showMessage('success', this.tr('ai_provider_activated', 'AI provider switched on.'));
                })
                .catch(err => { event.target.checked = false; this.showError(this.msg(err && err.response && err.response.data && err.response.data.message)); })
                .finally(() => { this.busyId = null; });
        },
        toggleEnabled(event) {
            const on = event.target.checked;
            this.toggling = true;
            axios.post(this.base + '/toggle', { enabled: on ? 1 : 0 })
                .then(r => {
                    this.apply(r.data.data);
                    if (r.data.status !== 1) { event.target.checked = this.enabled; this.showError(this.msg(r.data.message)); }
                })
                .catch(err => { event.target.checked = this.enabled; this.showError(this.msg(err && err.response && err.response.data && err.response.data.message)); })
                .finally(() => { this.toggling = false; });
        },
        featureLabel(feature) {
            const names = { chat: 'Chat reply suggestions', blog: 'Blog writing', translate: 'Translations', prompt_web: 'AI prompt (panel / website)', prompt_app: 'AI prompt (apps)' };
            return this.tr('ai_feature_' + feature, names[feature] || feature);
        },
    },
};
</script>

<style scoped>
.ai-muted { color: var(--ui-text-muted); }
.ai-title { color: var(--ui-heading); margin-bottom: 4px; }
.ai-using { margin-top: 6px; font-size: 0.875rem; color: var(--ui-text); }
.ai-using strong { color: var(--ui-heading); }
.ai-master { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 24px; padding-bottom: 14px; margin-bottom: 16px; border-bottom: 1px solid var(--ui-border); }
.flex-none { flex: none; }
.min-w-0 { min-width: 0; }
.ai-provider-list { border: 1px solid var(--ui-border); border-radius: var(--ui-radius, 10px); overflow: hidden; background: var(--ui-surface); }
.ai-provider + .ai-provider { border-top: 1px solid var(--ui-border); }
.ai-provider-row { display: flex; align-items: center; gap: 14px; padding: 13px 16px; cursor: pointer; }
.ai-provider-row:hover, .ai-provider.is-open .ai-provider-row { background: var(--ui-surface-muted); }
.ai-provider-row:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.ai-provider-name { font-weight: 600; color: var(--ui-heading); }
/* Always a light tile: several logos are black marks that vanish on a dark background. */
.ai-provider-logo { flex: 0 0 40px; width: 40px; height: 40px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; background: #fff; color: #475569; border: 1px solid var(--ui-border); }
.ai-provider-logo img { width: 24px; height: 24px; object-fit: contain; }
.ai-pill { flex: none; white-space: nowrap; font-size: 0.75rem; font-weight: 600; padding: 3px 10px; border-radius: 999px; border: 1px solid var(--ui-border-strong); background: var(--ui-surface-muted); color: var(--ui-text); }
.ai-pill.is-active { background: var(--ui-primary-soft); border-color: var(--theme-primary-500); color: var(--theme-primary-700, var(--ui-heading)); }
.ai-config-btn { flex: none; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; }
.ai-provider-config { padding: 16px 16px 16px calc(16px + 40px + 14px); border-top: 1px dashed var(--ui-border-strong); background: var(--ui-surface); }
.ai-field-label { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 1.5rem; margin-bottom: 6px; color: var(--ui-text); font-weight: 500; }
.ai-config-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 16px; }
.ai-usage-chevron { transition: transform .15s; transform: rotate(-90deg); }
.ai-usage-chevron.is-open { transform: rotate(0deg); }
@media (max-width: 767px) {
    .ai-provider-config { padding: 14px; }
}
@media (max-width: 575.98px) {
    .ai-provider-row { gap: 10px; padding: 12px; }
    .ai-config-actions .ms-auto { margin-left: 0 !important; width: 100%; }
    .ai-config-actions .ms-auto .btn { flex: 1; }
}
</style>
