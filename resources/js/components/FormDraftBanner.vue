<template>
    <div v-if="draft" class="fdb" role="status">
        <i class="bi bi-clock-history fdb-icon" aria-hidden="true"></i>
        <span class="fdb-text">
            {{ __('unsaved_draft_from', 'Unsaved draft from') }} <strong>{{ when }}</strong>
        </span>
        <span class="fdb-actions">
            <button type="button" class="btn btn-sm btn-primary fdb-restore" @click="$emit('restore')">
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> {{ __('restore', 'Restore') }}
            </button>
            <button type="button" class="btn btn-sm fdb-discard" @click="$emit('discard')">{{ __('discard', 'Discard') }}</button>
        </span>
    </div>
</template>

<script>
/**
 * "Unsaved draft from <time> - Restore / Discard" above a form (utils/formDraft.js).
 * <form-draft-banner :draft="formDraft" @restore="restoreFormDraft" @discard="discardFormDraft" />
 */
export default {
    name: 'FormDraftBanner',
    props: {
        draft: { type: Object, default: null }, // { savedAt }
    },
    emits: ['restore', 'discard'],
    computed: {
        when() {
            if (!this.draft || !this.draft.savedAt) return '';
            try {
                return new Date(this.draft.savedAt).toLocaleString(window.appLocale || undefined, {
                    day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
                });
            } catch (e) {
                return new Date(this.draft.savedAt).toLocaleString();
            }
        },
    },
};
</script>

<style scoped>
.fdb {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px 12px;
    margin-bottom: 12px;
    padding: 8px 12px;
    border-radius: var(--ui-radius);
    border: 1px solid color-mix(in srgb, var(--theme-info-500) 40%, transparent);
    background: color-mix(in srgb, var(--theme-info-500) 10%, transparent);
    color: var(--ui-text);
    font-size: 13px;
}

.fdb-icon {
    color: var(--theme-info-500);
    font-size: 16px;
}

.fdb-text {
    flex: 1 1 180px;
    min-width: 0;
}

.fdb-text strong {
    color: var(--ui-heading);
}

.fdb-actions {
    display: inline-flex;
    gap: 6px;
}

.fdb-restore {
    color: #fff;
}

.fdb-discard {
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--ui-border-strong);
}

.fdb-discard:hover {
    background: var(--ui-surface-muted);
}
</style>
