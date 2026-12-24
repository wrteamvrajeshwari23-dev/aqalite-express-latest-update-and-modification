<template>
    <div v-if="html" class="sk-ghost" aria-hidden="true" inert v-html="html"></div>
    <slot v-else></slot>
    <span v-if="html" class="visually-hidden" role="status">{{ label }}</span>
</template>

<script>
import { recallGhost } from './ghost';
import { loadingLabel } from './label';

// Shows the remembered ghost of the content named `name` (see ghost.js); the default slot is the
// fallback skeleton for the first time this content has not been seen yet.
export default {
    name: 'SkeletonGhost',
    props: {
        name: { type: String, required: true },
        // repeat ghosts: how many items to show (default: as many as last time)
        count: { type: Number, default: 0 },
    },
    computed: {
        label: loadingLabel,
        html() {
            const ghost = recallGhost(this.name);
            if (!ghost) return '';
            if (ghost.html) return ghost.html;
            const n = this.count || ghost.count || 1;
            return ghost.open + ghost.item.repeat(n) + ghost.close;
        },
    },
};
</script>
