<template>
    <div class="hb-title-style">
        <label class="hb-lbl">{{ __('display_variant') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('display_variant_hint')" /></label>
        <ChoiceChips v-model="cfg.variant" :cols="2" :options="variantOptions.map(o => ({ value: o.id, label: o.name }))" />

        <template v-if="hasTitle">
            <div class="mt-3">
                <TranslatableInput :label="__('section_title')" :model-value="cfg.section_title"
                    @update:model-value="cfg.section_title = $event" :languages="languages" :active-lang="activeLang" />
            </div>
            <div v-if="subtitle" class="mt-2">
                <TranslatableInput :label="__('subtitle')" :model-value="cfg.section_subtitle"
                    @update:model-value="cfg.section_subtitle = $event" :languages="languages" :active-lang="activeLang" />
            </div>
        </template>

        <!-- Colours: one row each, light and dark side by side -->
        <div v-if="hasTitle || cfg.variant === 'with_color'" class="hb-colors mt-3">
            <div v-if="hasTitle" class="hb-color-pair">
                <label class="hb-lbl">{{ __('text_color') }}</label>
                <div class="hb-color-pair__swatches">
                    <div class="hb-color-pair__item">
                        <ColorInput :model-value="cfg.text_color" @update:model-value="cfg.text_color = $event" />
                        <span>{{ __('light_theme') }}</span>
                    </div>
                    <div class="hb-color-pair__item">
                        <ColorInput :model-value="cfg.text_color_dark" @update:model-value="cfg.text_color_dark = $event" />
                        <span>{{ __('dark_theme') }}</span>
                    </div>
                </div>
            </div>
            <div v-if="cfg.variant === 'with_color'" class="hb-color-pair">
                <label class="hb-lbl">{{ __('background_color') }} <Info :size="13" class="hb-info" v-b-tooltip.hover :title="__('background_color_hint')" /></label>
                <div class="hb-color-pair__swatches">
                    <div class="hb-color-pair__item">
                        <ColorInput :model-value="cfg.background_color" @update:model-value="cfg.background_color = $event" />
                        <span>{{ __('light_theme') }}</span>
                    </div>
                    <div class="hb-color-pair__item">
                        <ColorInput :model-value="cfg.background_color_dark" @update:model-value="cfg.background_color_dark = $event" />
                        <span>{{ __('dark_theme') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="cfg.variant === 'with_background' && cfg.background_image" class="mt-3">
            <label class="hb-lbl">{{ __('background_image') }}</label>
            <div class="hb-uploads">
                <HbImageUpload :label="__('app')" :model-value="cfg.background_image.app" @update:model-value="cfg.background_image.app = $event" />
                <HbImageUpload :label="__('tablet')" :model-value="cfg.background_image.tablet" @update:model-value="cfg.background_image.tablet = $event" />
                <HbImageUpload :label="__('web')" :model-value="cfg.background_image.web" @update:model-value="cfg.background_image.web = $event" />
            </div>
            <div class="mt-2">
                <PlatformAspectInput :label="__('background_ratio')" :hint="__('background_ratio_hint')" :model-value="cfg[bgRatioKey]"
                    @update:model-value="cfg[bgRatioKey] = $event" />
            </div>
        </div>
    </div>
</template>

<script>
import { Info } from 'lucide-vue-next';
import ChoiceChips from './ChoiceChips.vue';
import TranslatableInput from './TranslatableInput.vue';
import ColorInput from './ColorInput.vue';
import HbImageUpload from './HbImageUpload.vue';
import PlatformAspectInput from './PlatformAspectInput.vue';

/** "Title & background" card content shared by every titled block type. Edits `cfg` in place. */
export default {
    name: 'TitleStyleFields',
    components: { Info, ChoiceChips, TranslatableInput, ColorInput, HbImageUpload, PlatformAspectInput },
    props: {
        cfg: { type: Object, required: true },
        variantOptions: { type: Array, required: true },
        hasTitle: { type: Boolean, default: false },
        subtitle: { type: Boolean, default: false },
        // Product sliders/tabs keep their background ratio in image_aspect (saved layouts rely on it).
        bgRatioKey: { type: String, default: 'bg_image_aspect' },
        languages: { type: Array, default: () => [] },
        activeLang: { type: [Number, String], default: null },
    },
};
</script>

<style scoped>
.hb-lbl {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: .78rem;
    font-weight: 600;
    color: var(--ui-text);
    margin-bottom: .3rem;
}
.hb-info { color: var(--ui-text-muted); cursor: help; }
.hb-colors {
    display: flex;
    flex-wrap: wrap;
    gap: .75rem 1.5rem;
}
.hb-color-pair { min-width: 0; }
.hb-color-pair__swatches {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem 1rem;
}
.hb-color-pair__item {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    font-size: .75rem;
    color: var(--ui-text-muted);
}
.hb-uploads {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: .5rem;
}
</style>
