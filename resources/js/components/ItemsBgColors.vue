<template>
    <div class="ibg" role="group" :aria-label="title">
        <div class="ibg__title">
            <span class="ibg__icon" aria-hidden="true"><i class="bi bi-palette"></i></span>
            <span class="min-w-0">
                <strong>{{ title }}</strong>
                <small>{{ __('items_background_hint', 'Card colour behind each item in the apps') }}</small>
            </span>
        </div>

        <div class="ibg__seg" role="radiogroup" :aria-label="__('items_background_color_mode', 'Items Background Colour')">
            <button v-for="m in modes" :key="m.value" type="button" role="radio" :aria-checked="mode === m.value ? 'true' : 'false'"
                :class="{ on: mode === m.value }" @click="$emit('update:mode', m.value)">{{ m.label }}</button>
        </div>

        <div v-if="mode === 'global'" class="ibg__colors">
            <label v-for="c in colors" :key="c.key" class="ibg-color">
                <span class="ibg-color__lbl"><i :class="c.icon" aria-hidden="true"></i>{{ c.label }}</span>
                <span class="ibg-color__chip" :style="{ '--chip': c.value || 'transparent' }" :title="__('pick_colour', 'Pick colour')">
                    <input type="color" :value="pickerValue(c.value, c.fallback)" :aria-label="c.label"
                        @input="$emit('update:' + c.key, $event.target.value)">
                </span>
                <input class="ibg-color__hex" :value="c.value" maxlength="9" spellcheck="false" :placeholder="c.fallback"
                    :aria-label="c.label + ' hex'" @input="$emit('update:' + c.key, $event.target.value.trim())">
                <button type="button" class="ibg-color__clear" :class="{ on: isTransparent(c.value) }"
                    :aria-pressed="isTransparent(c.value) ? 'true' : 'false'"
                    :title="isTransparent(c.value) ? __('transparent_on_hint', 'No background colour. Pick a colour to turn it off.') : __('transparent_hint', 'Use no background colour')"
                    @click.prevent="$emit('update:' + c.key, isTransparent(c.value) ? c.fallback : c.fallback + '00')">
                    <span class="ibg-color__checker" aria-hidden="true"></span>{{ __('transparent', 'Transparent') }}
                </button>
            </label>
        </div>
        <span v-else class="ibg__hint"><i class="bi bi-info-circle"></i>{{ __('item_wise_hint', 'Each item uses the colour set in its own edit form.') }}</span>

        <button type="button" class="btn btn-primary btn-sm ibg__save" :disabled="saving" @click="$emit('save')">
            <span v-if="saving" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>{{ __('save', 'Save') }}
        </button>
    </div>
</template>

<script>
/**
 * Compact one-row editor for the "items background colour" settings shared by Categories, Brands and Countries:
 * mode (global | item-wise) and, in global mode, the light- and dark-theme colours (hex, #rrggbbaa allowed).
 * v-model:mode, v-model:light, v-model:dark; emits 'save'.
 */
export default {
    name: 'ItemsBgColors',
    props: {
        mode: { type: String, default: 'global' },
        light: { type: String, default: '' },
        dark: { type: String, default: '' },
        saving: { type: Boolean, default: false },
        title: { type: String, default: '' },
    },
    emits: ['update:mode', 'update:light', 'update:dark', 'save'],
    computed: {
        modes() {
            return [
                { value: 'global', label: this.__('global', 'Global') },
                { value: 'item-wise', label: this.__('item_wise', 'Item Wise') },
            ];
        },
        colors() {
            return [
                { key: 'light', label: this.__('light', 'Light'), icon: 'bi bi-sun', value: this.light, fallback: '#ffffff' },
                { key: 'dark', label: this.__('dark', 'Dark'), icon: 'bi bi-moon', value: this.dark, fallback: '#000000' },
            ];
        },
    },
    methods: {
        pickerValue(v, fallback) {
            return /^#([0-9a-f]{6}|[0-9a-f]{8})$/i.test(v || '') ? v.slice(0, 7)
                : /^#[0-9a-f]{3}$/i.test(v || '') ? '#' + v.slice(1).split('').map(x => x + x).join('') : fallback;
        },
        isTransparent(v) {
            return /^#[0-9a-f]{6}00$/i.test(v || '') || v === 'transparent';
        },
    },
};
</script>

<style scoped>
.ibg {
    display: flex; flex-wrap: wrap; align-items: center; gap: 10px 12px;
    padding: 10px 14px; margin: 8px 0 12px;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 12px;
}
/* When the bar wraps (narrow screens), Save stays at the right instead of alone at the left. */
.ibg > :last-child { margin-inline-start: auto; }
body.theme-dark .ibg { background: var(--theme-neutral-900); border-color: var(--theme-neutral-700); }
.ibg__title { display: flex; align-items: center; gap: 10px; min-width: 200px; flex: 1 1 200px; margin-inline-end: auto; }
.ibg__title strong { display: block; font-size: 14px; color: var(--ui-heading, var(--ui-text)); line-height: 1.2; }
.ibg__title small { display: block; font-size: 12px; color: var(--ui-text-muted); }
.ibg__icon {
    width: 32px; height: 32px; flex: 0 0 32px; border-radius: 8px; display: grid; place-items: center;
    background: color-mix(in srgb, var(--theme-primary-500) 14%, transparent); color: var(--theme-primary-500);
}
.ibg__seg {
    display: inline-flex; padding: 3px; gap: 2px; border-radius: 9px;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border);
}
body.theme-dark .ibg__seg { background: var(--ui-surface-muted); border-color: var(--ui-border-strong); }
.ibg__seg button {
    border: 0; background: none; color: var(--ui-text-muted); font-weight: 600; font-size: 13px;
    padding: 5px 12px; border-radius: 7px; cursor: pointer; white-space: nowrap;
}
.ibg__seg button.on { background: var(--theme-primary-500); color: #fff; }
.ibg__seg button:not(.on):hover { color: var(--ui-text); }
.ibg__colors { display: flex; flex-wrap: wrap; gap: 8px 10px; }
.ibg-color {
    display: inline-flex; align-items: center; gap: 6px; margin: 0; padding: 3px 4px 3px 10px;
    border: 1px solid var(--ui-border); border-radius: 9px; background: var(--ui-surface);
}
body.theme-dark .ibg-color { background: var(--theme-neutral-900); border-color: var(--ui-border-strong); }
.ibg-color:focus-within { border-color: var(--theme-primary-500); }
.ibg-color__lbl { display: inline-flex; align-items: center; gap: 5px; font-size: 12.5px; font-weight: 600; color: var(--ui-text-muted); white-space: nowrap; }
/* Icon fonts sit off the text's centre line: give the sun / moon its own box and centre the glyph in it. */
.ibg-color__lbl i { display: flex; align-items: center; height: 1em; line-height: 1; }
.ibg-color__lbl i::before { display: block; line-height: 1; vertical-align: 0; }
.ibg-color__chip {
    position: relative; width: 24px; height: 24px; flex: 0 0 24px; border-radius: 50%; overflow: hidden; cursor: pointer;
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ui-text) 25%, transparent);
    background: linear-gradient(var(--chip), var(--chip)), repeating-conic-gradient(#cfd4d2 0 25%, #fff 0 50%) 0 0 / 10px 10px;
}
.ibg-color__chip input { position: absolute; inset: -6px; width: 36px; height: 36px; opacity: 0; cursor: pointer; border: 0; padding: 0; }
.ibg-color__hex {
    /* 9 characters (#rrggbbaa) in the monospace font, plus the side padding. */
    width: calc(9ch + 8px); flex: 0 0 auto; border: 0; background: transparent; color: var(--ui-text); font: 500 13px/1 ui-monospace, SFMono-Regular, Menlo, monospace;
    padding: 6px 2px; outline: none; text-transform: lowercase;
}
.ibg-color__clear {
    display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 9px; border-radius: 7px; cursor: pointer;
    border: 1px solid var(--ui-border); background: transparent; color: var(--ui-text-muted); font-size: 12px; font-weight: 600; white-space: nowrap;
}
.ibg-color__clear:hover { border-color: var(--theme-primary-500); color: var(--ui-text); }
.ibg-color__clear.on {
    border-color: var(--theme-primary-500); color: var(--theme-primary-500);
    background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent);
}
.ibg-color__checker {
    width: 12px; height: 12px; border-radius: 3px; flex: 0 0 12px;
    background: repeating-conic-gradient(#bfc5c2 0 25%, #fff 0 50%) 0 0 / 6px 6px;
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ui-text) 25%, transparent);
}
.ibg__hint { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--ui-text-muted); }
.ibg__save { min-width: 72px; }
@media (max-width: 575.98px) {
    .ibg__title { flex: 1 1 100%; }
    .ibg__save { margin-inline-start: auto; }
}
</style>
