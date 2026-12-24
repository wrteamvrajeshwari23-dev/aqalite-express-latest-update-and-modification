<template>
    <div class="uv-page">
        <page-header :title="title" :current="__('view')" :crumbs="listRoute ? [{ label: listRoute.label, to: listRoute.to }] : []">
            <template #actions>
                <div v-if="moduleFilter" class="uv-module-filter">
                    <AppSelect :model-value="module" :options="moduleOptions" label-key="name" track-by="id"
                        :searchable="false" :allow-empty="false" @update:model-value="$emit('update:module', $event || 'all')" />
                </div>
                <slot name="actions"></slot>
                <button type="button" class="btn btn-figma-filter d-inline-flex align-items-center gap-2" @click="goBack">
                    <i class="bi bi-arrow-left"></i> {{ __('back') }}
                </button>
            </template>
        </page-header>

        <div v-if="loading" class="uv-stack">
            <skeleton-block height="120px"></skeleton-block>
            <skeleton-cards :count="4"></skeleton-cards>
            <skeleton-table :rows="6"></skeleton-table>
        </div>
        <div v-else-if="notFound" class="figma-main-section-card text-center py-5 text-muted">
            <i class="bi bi-person-x fs-1 d-block mb-2"></i>{{ __('no_records_found') }}
        </div>
        <div v-else class="uv-stack">
            <slot></slot>
        </div>
    </div>
</template>

<script>
import SkeletonBlock from '../skeleton/SkeletonBlock.vue';
import SkeletonCards from '../skeleton/SkeletonCards.vue';
import SkeletonTable from '../skeleton/SkeletonTable.vue';

/**
 * Page frame shared by the customer / delivery boy / seller dashboards: title + breadcrumb, back
 * button (to the list it came from), optional module filter (v-model:module = id | 'all') and the
 * loading / not-found states. Content goes in the default slot, stacked with even spacing.
 */
export default {
    name: 'UserViewShell',
    components: { SkeletonBlock, SkeletonCards, SkeletonTable },
    props: {
        title: { type: String, required: true },
        listRoute: { type: Object, default: null }, // { to, label }
        loading: { type: Boolean, default: false },
        notFound: { type: Boolean, default: false },
        moduleFilter: { type: Boolean, default: false },
        module: { type: [String, Number], default: 'all' },
    },
    emits: ['update:module'],
    computed: {
        moduleOptions() {
            let mods = [];
            try { mods = JSON.parse(localStorage.getItem('modules')) || []; } catch (e) { mods = []; }
            return [{ id: 'all', name: __('all_modules') }].concat(mods.map(m => ({ id: m.id, name: m.name })));
        },
    },
    methods: {
        goBack() {
            if (window.history.state && window.history.state.back) this.$router.back();
            else if (this.listRoute) this.$router.push(this.listRoute.to);
        },
    },
};
</script>

<style scoped>
.uv-stack { display: flex; flex-direction: column; gap: 1rem; }
.uv-module-filter { min-width: 190px; }
</style>
