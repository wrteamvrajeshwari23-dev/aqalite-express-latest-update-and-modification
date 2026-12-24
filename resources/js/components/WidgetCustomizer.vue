<template>
    <BDropdown v-model="open" class="widget-customizer" strategy="fixed" placement="bottom-end" :offset="6" no-caret lazy
        auto-close="outside" :variant="null" toggle-class="btn-figma-columns d-inline-flex align-items-center gap-2"
        menu-class="widget-customizer__menu" :aria-label="__('customize_dashboard', 'Customize dashboard')">
        <template #button-content>
            <i class="bi bi-sliders"></i>
            <span>{{ __('customize', 'Customize') }}</span>
        </template>
        <li class="widget-customizer__head" role="presentation">{{ __('dashboard_widgets', 'Dashboard widgets') }}</li>
        <!-- Drag a row by its grip to reorder; the arrows do the same from the keyboard -->
        <draggable :model-value="items" item-key="key" tag="div" handle=".widget-customizer__grip" :animation="150"
            :force-fallback="true" ghost-class="widget-customizer__ghost" fallback-class="widget-customizer__dragging"
            @update:model-value="onDragged">
        <template #item="{ element: item, index }">
        <li role="presentation" class="widget-customizer__row">
            <span class="widget-customizer__grip" :title="__('drag_to_reorder', 'Drag to reorder')" aria-hidden="true">
                <i class="bi bi-grip-vertical"></i>
            </span>
            <div class="form-check mb-0 flex-grow-1 min-w-0">
                <input :id="uid + '-' + item.key" type="checkbox" class="form-check-input" :checked="!item.hidden"
                    @change="toggle(item)">
                <label class="form-check-label ms-2 text-truncate" :for="uid + '-' + item.key">{{ item.label }}</label>
            </div>
            <button type="button" class="widget-customizer__move" :disabled="index === 0"
                :aria-label="__('move_up', 'Move up') + ': ' + item.label" @click="move(index, -1)">
                <i class="bi bi-chevron-up"></i>
            </button>
            <button type="button" class="widget-customizer__move" :disabled="index === items.length - 1"
                :aria-label="__('move_down', 'Move down') + ': ' + item.label" @click="move(index, 1)">
                <i class="bi bi-chevron-down"></i>
            </button>
        </li>
        </template>
        </draggable>
        <li role="presentation" class="widget-customizer__foot">
            <button type="button" class="widget-customizer__reset" :disabled="isDefault" @click="reset">
                <i class="bi bi-arrow-counterclockwise"></i> {{ __('reset', 'Reset') }}
            </button>
        </li>
    </BDropdown>
</template>

<script>
import { getPref, setPref, syncPrefs } from '../utils/panelPrefs';
import draggable from 'vuedraggable';

let seq = 0;
const PREF_KEY = 'dashboard:layout';

/**
 * "Customize" menu of a dashboard: show / hide each widget and change their order, saved per login
 * (panelPrefs key 'dashboard:layout', localStorage + server).
 *
 *   <widget-customizer :widgets="[{ key: 'sales', label: 'Sales overview' }, ...]" v-model="layout" />
 *
 * `widgets` is the dashboard's own list in its default order. v-model is { order: [keys], hidden: [keys] }, already
 * applied from the saved copy before the first paint (the dashboard reads it to skip hidden widgets and their API calls).
 * Use layoutOf() / isShown() / orderOf() on the dashboard side.
 */
export default {
    name: 'WidgetCustomizer',
    components: { draggable },
    props: {
        widgets: { type: Array, required: true },
        modelValue: { type: Object, default: null },
    },
    emits: ['update:modelValue'],
    data() {
        return { uid: 'widgets-' + (++seq), open: false };
    },
    computed: {
        layout() {
            return normalizeLayout(this.modelValue, this.widgets);
        },
        items() {
            const byKey = Object.fromEntries(this.widgets.map(w => [w.key, w]));
            return this.layout.order.map(key => ({ key, label: byKey[key].label, hidden: this.layout.hidden.includes(key) }));
        },
        isDefault() {
            return !this.layout.hidden.length && this.layout.order.join() === this.widgets.map(w => w.key).join();
        },
    },
    created() {
        syncPrefs([PREF_KEY]).then(changed => {
            if (PREF_KEY in changed) this.$emit('update:modelValue', normalizeLayout(changed[PREF_KEY], this.widgets));
        });
    },
    methods: {
        commit(layout) {
            this.$emit('update:modelValue', layout);
            setPref(PREF_KEY, layout);
        },
        toggle(item) {
            const hidden = item.hidden ? this.layout.hidden.filter(k => k !== item.key) : [...this.layout.hidden, item.key];
            this.commit({ order: [...this.layout.order], hidden });
        },
        move(index, step) {
            const order = [...this.layout.order];
            const target = index + step;
            if (target < 0 || target >= order.length) return;
            [order[index], order[target]] = [order[target], order[index]];
            this.commit({ order, hidden: [...this.layout.hidden] });
        },
        onDragged(items) {
            this.commit({ order: items.map(i => i.key), hidden: [...this.layout.hidden] });
        },
        reset() {
            this.$emit('update:modelValue', normalizeLayout(null, this.widgets));
            setPref(PREF_KEY, null);
        },
    },
};

/** Saved layout -> { order, hidden } for these widgets (unknown keys dropped, new widgets added at their default place). */
export function normalizeLayout(saved, widgets) {
    const keys = widgets.map(w => w.key);
    const savedOrder = saved && Array.isArray(saved.order) ? saved.order.filter(k => keys.includes(k)) : [];
    const order = [...new Set(savedOrder)];
    keys.forEach((key, i) => {
        if (order.includes(key)) return;
        // A widget the saved copy does not know yet: put it after its default predecessor.
        const before = keys.slice(0, i).reverse().find(k => order.includes(k));
        order.splice(before ? order.indexOf(before) + 1 : 0, 0, key);
    });
    const hidden = saved && Array.isArray(saved.hidden) ? saved.hidden.filter(k => keys.includes(k)) : [];
    return { order, hidden };
}

/** The saved layout for a dashboard, read synchronously before the first paint. */
export function layoutOf(widgets) {
    return normalizeLayout(getPref(PREF_KEY, null), widgets);
}
</script>

<style scoped>
/* "Customize" lines up with the other header buttons: a global .btn rule gave it a 5px bottom margin, so its wrapper
   was 43px for a 38px button and the centred row lifted it. */
.widget-customizer {
    display: inline-flex;
    align-items: center;
    vertical-align: middle;
}
.widget-customizer :deep(> .btn) {
    margin-bottom: 0;
}
.widget-customizer :deep(.widget-customizer__menu) {
    min-width: 260px;
    max-width: min(320px, calc(100vw - 24px));
    max-height: min(420px, calc(100vh - 120px));
    overflow-y: auto;
    padding: 6px 0;
    background: var(--ui-surface);
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    box-shadow: var(--ui-shadow);
}
.widget-customizer__head {
    padding: 6px 14px 8px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: var(--ui-text-muted);
    list-style: none;
}
.widget-customizer__row {
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 4px 8px 4px 14px;
    list-style: none;
}
.widget-customizer__row:hover { background: var(--ui-surface-muted); }
.widget-customizer__grip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    margin-inline-start: -8px;
    color: var(--ui-text-subtle);
    cursor: grab;
    touch-action: none;
    flex: 0 0 auto;
}
.widget-customizer__grip:hover { color: var(--theme-primary-600); }
.widget-customizer__grip:active { cursor: grabbing; }
.widget-customizer__ghost { opacity: .4; }
.widget-customizer__dragging { background: var(--ui-surface); box-shadow: var(--ui-shadow-lg); border-radius: var(--ui-radius); }
:global(body.theme-dark) .widget-customizer__grip,
:global(body.theme-dark) .widget-customizer__grip i { color: var(--ui-text-subtle) !important; }
:global(body.theme-dark) .widget-customizer__grip:hover i { color: var(--theme-primary-400) !important; }
.widget-customizer__row .form-check-label {
    display: inline-block;
    max-width: 170px;
    color: var(--ui-text);
    font-size: 14px;
    vertical-align: middle;
    cursor: pointer;
}
.widget-customizer__move {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    flex-shrink: 0;
    padding: 0;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius-sm);
    background: var(--ui-surface);
    color: var(--ui-text);
}
.widget-customizer__move:hover:not(:disabled),
.widget-customizer__move:focus-visible {
    border-color: var(--ui-border-strong);
    background: var(--ui-primary-soft);
    color: var(--theme-primary-500);
    outline: none;
}
.widget-customizer__move:disabled { opacity: 0.4; cursor: default; }
.widget-customizer__foot {
    margin-top: 6px;
    padding: 8px 14px 4px;
    border-top: 1px solid var(--ui-border);
    list-style: none;
}
.widget-customizer__reset {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 2px 0;
    border: 0;
    background: none;
    color: var(--theme-primary-500);
    font-size: 13px;
}
.widget-customizer__reset:hover:not(:disabled),
.widget-customizer__reset:focus-visible { text-decoration: underline; outline: none; }
.widget-customizer__reset:disabled { color: var(--ui-text-muted); cursor: default; }
</style>
