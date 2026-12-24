<template>
    <div class="empty-state" :class="{ 'empty-state--compact': compact }" role="status">
        <span class="empty-state__icon" aria-hidden="true"><i :class="'bi bi-' + icon"></i></span>
        <p class="empty-state__title">{{ title || __('no_records_found', 'No records found') }}</p>
        <p v-if="text" class="empty-state__text">{{ text }}</p>
        <div v-if="actionLabel || $slots.default" class="empty-state__actions">
            <slot>
                <router-link v-if="actionTo" :to="actionTo" class="btn btn-primary btn-sm empty-state__btn">
                    <i v-if="actionIcon" :class="'bi bi-' + actionIcon"></i> {{ actionLabel }}
                </router-link>
                <button v-else type="button" class="btn btn-primary btn-sm empty-state__btn" @click="$emit('action')">
                    <i v-if="actionIcon" :class="'bi bi-' + actionIcon"></i> {{ actionLabel }}
                </button>
            </slot>
        </div>
    </div>
</template>

<script>
/**
 * Shared empty state for lists and cards: icon, title, optional text and one action.
 *   <empty-state :title="__('no_promo_codes')" :action-label="__('add_promo_code')" action-to="/promo_code/create" />
 *   <empty-state icon="search" :title="__('no_matches')" :text="__('try_other_filters')" />
 * The action is a link with `action-to`, else a button that emits `action`; the default slot replaces it.
 * `action-icon` (default plus; '' = none) is the action's Bootstrap icon.
 */
export default {
    name: 'EmptyState',
    props: {
        icon: { type: String, default: 'inbox' },
        title: { type: String, default: '' },
        text: { type: String, default: '' },
        actionLabel: { type: String, default: '' },
        actionTo: { type: [String, Object], default: null },
        actionIcon: { type: String, default: 'plus' }, // '' for an action that does not add something
        compact: { type: Boolean, default: false },
    },
    emits: ['action'],
};
</script>

<style scoped>
.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 40px 16px;
    text-align: center;
    color: var(--ui-text-muted);
}
.empty-state--compact { padding: 20px 12px; }
.empty-state__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 48px;
    margin-bottom: 4px;
    border-radius: 50%;
    border: 1px solid var(--ui-border);
    background: var(--ui-surface-muted);
    color: var(--ui-text-muted);
    font-size: 20px;
}
.empty-state--compact .empty-state__icon { width: 36px; height: 36px; font-size: 16px; }
.empty-state__title { margin: 0; color: var(--ui-heading); font-weight: 600; font-size: 14px; }
.empty-state__text { margin: 0; max-width: 380px; font-size: 13px; color: var(--ui-text-muted); }
.empty-state__actions { margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap; justify-content: center; }
.empty-state__btn { color: #fff; }
</style>
