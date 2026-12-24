<template>
    <!-- "Write with AI": an instruction + tone, then the screen's own form is filled with the draft (nothing is saved). -->
    <div v-if="available" class="ai-writer" :class="{ 'is-open': open }">
        <button type="button" class="ai-writer__toggle" :aria-expanded="open ? 'true' : 'false'" :aria-controls="uid" @click="open = !open">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>
            <span>{{ label || __('write_with_ai', 'Write with AI') }}</span>
            <i class="bi ms-auto" :class="open ? 'bi-chevron-up' : 'bi-chevron-down'" aria-hidden="true"></i>
        </button>
        <div v-show="open" :id="uid" class="ai-writer__body">
            <label class="ai-writer__label" :for="uid + '_text'">{{ promptLabel || __('ai_what_to_write', 'What should it say?') }}</label>
            <textarea :id="uid + '_text'" v-model="instruction" class="form-control" rows="2" maxlength="500"
                :placeholder="placeholder || __('ai_instruction_placeholder', 'e.g. Remind the customer kindly that items are waiting in the cart')"
                @keydown.ctrl.enter.prevent="generate" @keydown.meta.enter.prevent="generate"></textarea>
            <div v-if="withTone" class="ai-writer__tones" role="group" :aria-label="__('ai_tone', 'Tone')">
                <span class="ai-writer__tone-label">{{ __('ai_tone', 'Tone') }}</span>
                <button v-for="t in tones" :key="t" type="button" class="ai-writer__tone" :class="{ 'is-active': tone === t }"
                    :aria-pressed="tone === t ? 'true' : 'false'" @click="tone = t">{{ toneName(t) }}</button>
            </div>
            <p v-if="error" class="ai-writer__error" role="alert"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ error }}</p>
            <p v-if="note" class="ai-writer__note">{{ note }}</p>
            <div class="ai-writer__actions">
                <small class="ai-writer__hint">{{ __('ai_draft_hint', 'AI fills the form below; check it before saving.') }}</small>
                <button type="button" class="btn btn-sm btn-primary" :disabled="busy || (requireInstruction && !instruction.trim())" @click="generate">
                    <b-spinner v-if="busy" small></b-spinner>
                    <i v-else class="bi bi-lightbulb" aria-hidden="true"></i>
                    {{ busy ? __('ai_is_generating', 'AI is generating...') : __('generate', 'Generate') }}
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';

// One status request per page load, shared by every box (AI on/off, tones, a seller's access).
let statusPromise = null;
let seq = 0;
export function aiStatus(apiUrl) {
    if (!statusPromise) {
        statusPromise = axios.get(apiUrl + '/ai_settings/status')
            .then(({ data }) => (data && data.status === 1 ? data.data : { enabled: false }))
            .catch(() => ({ enabled: false }));
    }
    return statusPromise;
}
export function resetAiStatus() { statusPromise = null; }

export default {
    name: 'AiWriterBox',
    props: {
        url: { type: String, required: true },            // full endpoint URL
        payload: { type: Function, default: () => ({}) },  // extra fields at generate time
        sellerFeature: { type: String, default: '' },      // 'product' | 'chat': hidden when Seller AI access blocks it
        label: { type: String, default: '' },
        promptLabel: { type: String, default: '' },
        placeholder: { type: String, default: '' },
        instructionKey: { type: String, default: 'instruction' },
        withTone: { type: Boolean, default: true },
        requireInstruction: { type: Boolean, default: false },
        startOpen: { type: Boolean, default: false },
    },
    emits: ['result'],
    data() {
        return {
            uid: 'aiw' + (++seq), available: false, open: this.startOpen, busy: false,
            instruction: '', tone: 'friendly', tones: ['friendly', 'formal', 'short', 'urgent', 'festive'], error: '', note: '',
        };
    },
    created() {
        aiStatus(this.$apiUrl).then(s => {
            if (Array.isArray(s.tones) && s.tones.length) this.tones = s.tones;
            let ok = !!s.enabled;
            if (ok && s.seller) {
                ok = !!s.seller.enabled && (!this.sellerFeature || !s.seller.features || !s.seller.features[this.sellerFeature] || s.seller.features[this.sellerFeature].allowed);
            }
            this.available = ok;
        });
    },
    methods: {
        toneName(t) {
            const names = { friendly: 'Friendly', formal: 'Formal', short: 'Short', urgent: 'Urgent', festive: 'Festive' };
            return this.__('ai_tone_' + t, names[t] || t);
        },
        generate() {
            if (this.busy) return;
            this.busy = true; this.error = ''; this.note = '';
            const body = { ...this.payload(), [this.instructionKey]: this.instruction.trim(), tone: this.tone };
            axios.post(this.url, body)
                .then(({ data }) => {
                    if (data && data.status === 1) {
                        this.$emit('result', data.data || {}, (msg) => { this.note = msg || ''; });
                    } else {
                        this.error = (data && data.message) || this.__('ai_generation_failed', 'AI could not write this. Please try again.');
                    }
                })
                .catch(e => {
                    this.error = (e.response && e.response.data && e.response.data.message) || this.__('ai_generation_failed', 'AI could not write this. Please try again.');
                })
                .finally(() => { this.busy = false; });
        },
    },
};
</script>

<style scoped>
.ai-writer { border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 8px); background: var(--ui-surface-muted); margin-bottom: 14px; }
.ai-writer__toggle { display: flex; align-items: center; gap: 8px; width: 100%; padding: 9px 12px; border: 0; background: transparent; color: var(--ui-heading); font-weight: 600; font-size: 14px; text-align: start; border-radius: inherit; }
.ai-writer__toggle:hover { color: var(--theme-primary-600); }
:global(body.theme-dark) .ai-writer__toggle:hover { color: var(--theme-primary-400); }
.ai-writer__toggle:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.ai-writer__body { padding: 0 12px 12px; }
.ai-writer__label { display: block; font-size: 13px; color: var(--ui-text-muted); margin-bottom: 4px; }
.ai-writer__tones { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 8px; }
.ai-writer__tone-label { font-size: 13px; color: var(--ui-text-muted); margin-inline-end: 2px; }
.ai-writer__tone { border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); border-radius: 999px; padding: 2px 10px; font-size: 12.5px; line-height: 1.6; }
.ai-writer__tone:hover { border-color: var(--theme-primary-500); }
.ai-writer__tone.is-active { background: var(--theme-primary-600); border-color: var(--theme-primary-600); color: #fff; }
:global(body.theme-dark) .ai-writer__tone.is-active { background: var(--theme-primary-500); border-color: var(--theme-primary-500); }
.ai-writer__error { margin: 8px 0 0; font-size: 13px; color: var(--theme-error-600); }
:global(body.theme-dark) .ai-writer__error { color: var(--theme-error-400); }
.ai-writer__note { margin: 8px 0 0; font-size: 13px; color: var(--ui-text-muted); }
.ai-writer__actions { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 10px; flex-wrap: wrap; }
.ai-writer__hint { color: var(--ui-text-muted); }
.ai-writer__actions .btn { display: inline-flex; align-items: center; gap: 6px; }
</style>
