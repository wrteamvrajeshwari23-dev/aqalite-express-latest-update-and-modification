<template>
    <div>
        <page-header :title="tr('ai_settings', 'AI Settings')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" spacing="mb-4" />
        <div class="card">
            <div class="card-body">
                <ai-providers :readonly="readonly" :can-edit="$can('ai_settings')" />
            </div>
        </div>
        <seller-ai-access-card class="mt-4" :can-edit="$can('ai_settings') && !readonly" />
    </div>
</template>

<script>
import AiProviders from '../../components/AiProviders.vue';
import SellerAiAccessCard from '../../components/SellerAiAccessCard.vue';

/** Settings > AI Settings: which AI service eMarket uses (OpenAI, Claude, Gemini, Groq, ...). */
export default {
    components: { AiProviders, SellerAiAccessCard },
    computed: {
        // Demo mode: only the first super admin may change keys.
        readonly() {
            const user = JSON.parse(localStorage.getItem('user') || 'null');
            return Number(this.$isDemo) === 1 && !(user && Number(user.id) === 1);
        },
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
    },
};
</script>
