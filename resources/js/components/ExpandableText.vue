<template>
    <span v-if="!hasText" class="expandable-text__none">{{ placeholder }}</span>
    <span v-else-if="!isLong" class="expandable-text">{{ text }}</span>
    <button v-else type="button" class="expandable-text expandable-text--toggle" :class="{ 'is-open': open }"
        :aria-expanded="open ? 'true' : 'false'" :title="open ? '' : text" @click.stop="open = !open">
        <span class="expandable-text__body">{{ open ? text : shortText }}</span>
        <span class="expandable-text__more">{{ open ? __('show_less', 'Less') : __('show_more', 'More') }}</span>
    </button>
</template>

<script>
/**
 * Long text in a table cell: shows the first `limit` characters with a "More" link; tap / click (or Enter) shows all.
 * Works on phones (no hover needed). Short text is shown as plain text; empty text shows `placeholder`.
 *
 *   <expandable-text :text="row.item.message" />
 *   <expandable-text :text="row.item.remark" :limit="60" placeholder="-" />
 *
 * Props: text (String), limit (Number, default 40 characters), placeholder (String, default '-').
 */
export default {
    name: 'ExpandableText',
    props: {
        text: { type: [String, Number], default: '' },
        limit: { type: Number, default: 40 },
        placeholder: { type: String, default: '-' },
    },
    data() {
        return { open: false };
    },
    computed: {
        hasText() {
            return this.text !== null && this.text !== undefined && String(this.text).trim() !== '';
        },
        isLong() {
            return String(this.text).length > this.limit;
        },
        shortText() {
            return String(this.text).slice(0, this.limit).trimEnd() + '…';
        },
    },
};
</script>

<style scoped>
.expandable-text {
    display: inline-block;
    max-width: 320px;
    white-space: normal;
    word-break: break-word;
    text-align: start;
    color: var(--ui-text);
}

.expandable-text--toggle {
    padding: 0;
    border: 0;
    background: transparent;
    font: inherit;
    cursor: pointer;
}

.expandable-text--toggle:focus-visible {
    outline: 2px solid var(--theme-primary-500);
    outline-offset: 2px;
    border-radius: var(--ui-radius-sm);
}

.expandable-text__more {
    margin-inline-start: 6px;
    font-size: 12px;
    font-weight: 600;
    color: var(--theme-primary-500);
    white-space: nowrap;
}

.expandable-text--toggle:hover .expandable-text__more {
    text-decoration: underline;
}

.expandable-text__none {
    color: var(--ui-text-muted);
}

/* the global dark text reset turns spans white: keep the link colour and muted dash */
:global(body.theme-dark) .expandable-text__more {
    color: var(--theme-primary-400, var(--theme-primary-500)) !important;
}
:global(body.theme-dark) .expandable-text__none {
    color: var(--ui-text-muted) !important;
}
</style>
