<template>
    <span class="sk" :class="{ 'sk--circle': circle }" :style="style" aria-hidden="true"></span>
</template>

<script>
// One shimmering placeholder shape. Width/height take any CSS length; circle makes it round.
export default {
    name: 'SkeletonBlock',
    props: {
        width: { type: [String, Number], default: null },
        height: { type: [String, Number], default: null },
        radius: { type: [String, Number], default: null },
        circle: { type: Boolean, default: false },
    },
    computed: {
        style() {
            // bare numbers (40 or "40") are pixels; anything else is used as given ("60%", "1rem", var(...))
            const css = (v) => (typeof v === 'number' || /^\d+(\.\d+)?$/.test(v) ? v + 'px' : v);
            const style = {};
            if (this.width != null) style.width = css(this.width);
            if (this.height != null) style.height = css(this.height);
            if (this.circle && this.width != null && this.height == null) style.height = css(this.width);
            if (this.radius != null) style.borderRadius = css(this.radius);
            return style;
        },
    },
};
</script>
