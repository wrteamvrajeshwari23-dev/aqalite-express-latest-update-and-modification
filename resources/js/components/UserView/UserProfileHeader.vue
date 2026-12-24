<template>
    <div class="uv-header">
        <div class="uv-avatar" :class="{ 'is-square': square }">
            <img v-if="avatarUrl" :src="avatarUrl" :alt="name" @error="$event.target.style.display = 'none'">
            <span v-else>{{ initialsText }}</span>
        </div>

        <div class="uv-main">
            <div class="uv-name-row">
                <h4 class="uv-name">{{ name || '—' }}</h4>
                <span v-if="status" class="figma-status-pill" :class="'bg-' + status.tone">{{ status.label }}</span>
                <slot name="badges"></slot>
            </div>
            <div v-if="subtitle" class="uv-subtitle">{{ subtitle }}</div>
            <div class="uv-contacts">
                <span v-for="(c, i) in visibleContacts" :key="i" class="uv-contact">
                    <i :class="c.icon"></i>
                    <a v-if="c.href" :href="c.href" target="_blank" rel="noopener">{{ c.text }}</a>
                    <template v-else>{{ c.text }}</template>
                </span>
            </div>
            <div v-if="meta" class="uv-meta">{{ meta }}</div>
            <div v-if="remark" class="uv-remark"><i class="bi bi-exclamation-circle"></i> {{ remark }}</div>
        </div>

        <div v-if="$slots.aside" class="uv-aside">
            <slot name="aside"></slot>
        </div>
    </div>
</template>

<script>
import { initials } from './userView.js';

/**
 * Profile card at the top of the customer / delivery boy / seller dashboards.
 * contacts: [{ icon: 'bi bi-telephone', text, href? }] - empty texts are skipped.
 * Slots: `aside` (right side: role info, switches, documents), `badges` (next to the status pill).
 */
export default {
    name: 'UserProfileHeader',
    props: {
        name: { type: String, default: '' },
        subtitle: { type: String, default: '' },
        avatarUrl: { type: String, default: '' },
        square: { type: Boolean, default: false },
        status: { type: Object, default: null },
        contacts: { type: Array, default: () => [] },
        meta: { type: String, default: '' },
        remark: { type: String, default: '' },
    },
    computed: {
        initialsText() { return initials(this.name); },
        visibleContacts() { return this.contacts.filter(c => c && c.text); },
    },
};
</script>

<style scoped>
.uv-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 1rem 1.25rem;
    padding: 1.25rem;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: 14px;
}
.uv-avatar {
    width: 72px;
    height: 72px;
    flex: 0 0 72px;
    border-radius: 50%;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background: color-mix(in srgb, var(--theme-primary-500) 14%, var(--ui-surface));
    color: var(--theme-primary-600, var(--theme-primary-500));
    font-size: 1.5rem;
    font-weight: 800;
    border: 1px solid var(--ui-border);
}
.uv-avatar.is-square { border-radius: 16px; background: var(--ui-surface); }
.uv-avatar img { width: 100%; height: 100%; object-fit: cover; }
.uv-avatar.is-square img { object-fit: contain; padding: 4px; }
.uv-main { flex: 1 1 280px; min-width: 0; }
.uv-name-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
.uv-name { margin: 0; font-size: 1.3rem; font-weight: 800; color: var(--ui-text); }
.uv-subtitle { margin-top: .15rem; font-size: .88rem; font-weight: 600; color: var(--ui-text-muted); }
.uv-contacts { display: flex; flex-wrap: wrap; gap: .35rem 1.1rem; margin-top: .55rem; font-size: .85rem; color: var(--ui-text); }
.uv-contact { display: inline-flex; align-items: center; gap: .35rem; min-width: 0; overflow-wrap: anywhere; }
.uv-contact i { color: var(--theme-primary-500); }
.uv-contact a { color: inherit; text-decoration: underline dotted; }
.uv-meta { margin-top: .35rem; font-size: .8rem; color: var(--ui-text-muted); }
.uv-remark { margin-top: .35rem; font-size: .8rem; color: var(--theme-error-500, #dc2626); }
.uv-aside {
    flex: 0 1 auto;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: .55rem;
    margin-inline-start: auto;
}
@media (max-width: 767.98px) {
    .uv-header { padding: 1rem; }
    .uv-avatar { width: 56px; height: 56px; flex-basis: 56px; font-size: 1.2rem; }
    .uv-aside { align-items: flex-start; margin-inline-start: 0; width: 100%; }
}
</style>
