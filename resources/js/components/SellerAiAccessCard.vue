<template>
    <!-- Settings > AI Settings > Seller AI access: one policy for every seller (owners and their staff). -->
    <form class="card settings-section-card" novalidate @submit.prevent="save">
        <div class="card-header">
            <h4 class="card-title float-none">{{ __('seller_ai_access', 'Seller AI access') }}</h4>
            <p class="settings-card-desc">{{ __('seller_ai_access_desc', 'Choose where sellers may use AI and how much. Limits are tokens per seller per calendar month, shared by the seller\'s staff. Leave a limit empty for no limit.') }}</p>
        </div>
        <div class="card-body" v-if="!loaded">
            <div class="text-center py-4"><b-spinner small></b-spinner></div>
        </div>
        <div class="card-body" v-else>
            <div class="setting-rows">
                <div class="setting-row">
                    <div class="setting-row__text">
                        <label class="setting-row__label" for="sai_enabled">{{ __('allow_sellers_ai', 'Allow sellers to use AI') }}</label>
                        <p class="setting-row__desc">{{ __('allow_sellers_ai_help', 'Off: no AI buttons in the seller panel at all.') }}</p>
                    </div>
                    <div class="setting-row__control form-check form-switch">
                        <input id="sai_enabled" class="form-check-input" type="checkbox" role="switch" v-model="p.enabled" :true-value="1" :false-value="0" :disabled="!canEdit">
                    </div>
                    <div class="setting-row__extra" v-if="p.enabled">
                        <label class="sai-limit-label" for="sai_total">{{ __('monthly_token_limit_all', 'Monthly token limit per seller (all AI features)') }}</label>
                        <div class="sai-limit">
                            <input id="sai_total" type="number" min="1" step="1000" class="form-control" v-model="p.monthly_tokens" :placeholder="__('no_limit', 'No limit')" :disabled="!canEdit">
                            <span class="sai-limit-unit">{{ __('tokens', 'tokens') }}</span>
                        </div>
                    </div>
                </div>

                <template v-if="p.enabled">
                    <div class="setting-row" v-for="f in features" :key="f.key">
                        <div class="setting-row__text">
                            <label class="setting-row__label" :for="'sai_' + f.key">{{ f.label }}</label>
                            <p class="setting-row__desc">{{ f.desc }}</p>
                        </div>
                        <div class="setting-row__control form-check form-switch">
                            <input :id="'sai_' + f.key" class="form-check-input" type="checkbox" role="switch" v-model="p.features[f.key].enabled" :true-value="1" :false-value="0" :disabled="!canEdit">
                        </div>
                        <div class="setting-row__extra" v-if="p.features[f.key].enabled">
                            <label class="sai-limit-label" :for="'sai_' + f.key + '_limit'">{{ __('monthly_token_limit', 'Monthly token limit per seller') }}</label>
                            <div class="sai-limit">
                                <input :id="'sai_' + f.key + '_limit'" type="number" min="1" step="1000" class="form-control" v-model="p.features[f.key].monthly_tokens" :placeholder="__('no_limit', 'No limit')" :disabled="!canEdit">
                                <span class="sai-limit-unit">{{ __('tokens', 'tokens') }}</span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div v-if="top.length" class="sai-usage">
                <h6 class="settings-group-title">{{ __('seller_ai_usage_this_month', 'Top sellers this month') }}</h6>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 sai-table">
                        <thead><tr><th scope="col">{{ __('store', 'Store') }}</th><th scope="col" class="text-end">{{ __('ai_calls', 'Calls') }}</th><th scope="col" class="text-end">{{ __('tokens', 'tokens') }}</th></tr></thead>
                        <tbody>
                            <tr v-for="r in top" :key="r.seller_id">
                                <td>{{ r.store_name || ('#' + r.seller_id) }}</td>
                                <td class="text-end">{{ Number(r.calls).toLocaleString() }}</td>
                                <td class="text-end">
                                    {{ Number(r.tokens).toLocaleString() }}
                                    <span v-if="limitTotal && r.tokens >= limitTotal" class="sai-badge">{{ __('limit_reached', 'Limit reached') }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end" v-if="loaded && canEdit">
            <b-button type="submit" variant="primary" :disabled="saving">
                <b-spinner v-if="saving" small></b-spinner><i v-else class="bi bi-check2"></i>
                {{ __('save', 'Save') }}
            </b-button>
        </div>
    </form>
</template>

<script>
import axios from 'axios';

const blank = () => ({ enabled: 1, monthly_tokens: '', features: { chat: { enabled: 1, monthly_tokens: '' }, product: { enabled: 1, monthly_tokens: '' } } });

export default {
    name: 'SellerAiAccessCard',
    props: { canEdit: { type: Boolean, default: true } },
    data() {
        return { loaded: false, saving: false, p: blank(), top: [] };
    },
    computed: {
        url() { return this.$apiUrl + '/ai_settings/seller_access'; },
        features() {
            return [
                { key: 'chat', label: this.__('ai_in_chat', 'AI in chat'), desc: this.__('ai_in_chat_help', 'Suggested replies, summaries and "improve my message" in the seller\'s chats.') },
                { key: 'product', label: this.__('ai_in_products', 'AI in product add / edit'), desc: this.__('ai_in_products_help', 'Write description, SEO and tags, and translate product fields.') },
            ];
        },
        limitTotal() { return Number(this.p.monthly_tokens) || 0; },
    },
    created() { this.load(); },
    methods: {
        apply(policy) {
            const p = policy || {};
            const b = blank();
            this.p = {
                enabled: Number(p.enabled ?? 1) ? 1 : 0,
                monthly_tokens: p.monthly_tokens ?? '',
                features: Object.fromEntries(Object.keys(b.features).map(k => {
                    const f = (p.features && p.features[k]) || {};
                    return [k, { enabled: Number(f.enabled ?? 1) ? 1 : 0, monthly_tokens: f.monthly_tokens ?? '' }];
                })),
            };
        },
        load() {
            axios.get(this.url)
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.apply(data.data.policy);
                        this.top = Array.isArray(data.data.top_sellers) ? data.data.top_sellers : [];
                    }
                })
                .catch(() => {})
                .finally(() => { this.loaded = true; });
        },
        save() {
            this.saving = true;
            axios.post(this.url, this.p)
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.apply(data.data.policy);
                        this.showMessage('success', data.message);
                    } else {
                        this.showError((data && data.message) || __('something_went_wrong', 'Something went wrong'));
                    }
                })
                .catch(e => this.showError((e.response && e.response.data && e.response.data.message) || __('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.saving = false; });
        },
    },
};
</script>

<style scoped>
.sai-limit-label { display: block; font-size: 13px; color: var(--ui-text-muted); margin-bottom: 4px; }
.sai-limit { display: flex; align-items: center; gap: 8px; max-width: 320px; }
.sai-limit-unit { color: var(--ui-text-muted); font-size: 13px; white-space: nowrap; }
.sai-usage { margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--ui-border); }
.sai-table th { color: var(--ui-text-muted); font-weight: 600; font-size: 12.5px; border-color: var(--ui-border); }
.sai-table td { color: var(--ui-text); border-color: var(--ui-border); }
.sai-badge { display: inline-block; margin-inline-start: 6px; padding: 1px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600;
    color: var(--theme-error-600); border: 1px solid var(--theme-error-600); }
:global(body.theme-dark) .sai-badge { color: var(--theme-error-400); border-color: var(--theme-error-400); }
</style>
