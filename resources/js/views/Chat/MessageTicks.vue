<template>
    <!-- One faded tick: sent. Two coloured ticks: read. -->
    <span class="msg-ticks" :class="{ read }" :title="label" role="img" :aria-label="label">
        <CheckCheck v-if="read" :size="14" /><Check v-else :size="14" />
    </span>
</template>

<script>
import { Check, CheckCheck } from 'lucide-vue-next';

export default {
    components: { Check, CheckCheck },
    props: { read: Boolean, label: { type: String, default: '' } },
};
</script>

<style scoped>
.msg-ticks { display: inline-flex; opacity: 0.7; }
.msg-ticks.read { opacity: 1; color: #bae6fd; /* sits on the primary bubble / dark media badge in both themes */ }
</style>
