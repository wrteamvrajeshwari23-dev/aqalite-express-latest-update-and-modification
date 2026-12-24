<template>
    <!-- A zero-width space keeps this exactly one text line of the parent's font tall, so a value
         swapped for this placeholder (and back) never changes the height of what holds it. -->
    <span class="sk-inline" :style="{ width: width }" aria-hidden="true">&#8203;</span>
</template>

<script>
// Inline placeholder for one value / line of text inside the real markup.
export default {
    name: 'SkeletonValue',
    props: {
        width: { type: String, default: '3em' },
    },
};
</script>
