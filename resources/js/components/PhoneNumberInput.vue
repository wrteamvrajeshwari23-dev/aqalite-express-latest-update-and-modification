<template>
    <div class="phone-input">
        <AppSelect class="phone-input__code" :model-value="iso" :options="codeOptions" :allow-empty="false"
            :placeholder="dial || '+'" :aria-label="__('country_code', 'Country code')" @update:model-value="onCode" />
        <input :id="id" type="tel" class="form-control phone-input__number" :value="local" inputmode="tel"
            autocomplete="tel-national" :placeholder="placeholder" maxlength="18" @input="onNumber" @paste="onPaste" />
    </div>
</template>

<script>
import AppSelect from './AppSelect.vue';
import countryData from '../../../config/Country.json';

/**
 * Phone number with a country code picker. v-model is the full international number: "+" then the country code and
 * the number, digits only ("+916359302924"). A value without "+" (an old plain number) is read with defaultCode.
 * Pasting "+91 63593 02924" picks the country and fills the number.
 *
 *   <phone-number-input v-model="form.support_number" :default-code="store.country_code" />
 */
const COUNTRIES = countryData.map(c => ({ ...c, digits: c.dial_code.replace(/\D/g, '') }));
// Longest code first, so +1268 (Antigua) wins over +1 (USA) when reading a number.
const BY_LENGTH = [...COUNTRIES].sort((a, b) => b.digits.length - a.digits.length);

export default {
    name: 'PhoneNumberInput',
    components: { AppSelect },
    props: {
        modelValue: { type: String, default: '' },
        defaultCode: { type: String, default: '' }, // "+91"
        placeholder: { type: String, default: '' },
        id: { type: String, default: undefined },
    },
    emits: ['update:modelValue'],
    data() {
        return { iso: '', local: '' };
    },
    computed: {
        codeOptions() {
            return COUNTRIES.map(c => ({ id: c.code, name: `${c.dial_code} ${c.name}` }));
        },
        dial() {
            const c = COUNTRIES.find(x => x.code === this.iso);
            return c ? c.dial_code : '';
        },
        value() {
            return this.local ? (this.dial || '+') + this.local : '';
        },
    },
    watch: {
        modelValue: { immediate: true, handler(v) { if ((v || '') !== this.value) this.read(v); } },
        defaultCode() { if (!this.local && !this.iso) this.read(this.modelValue); },
    },
    methods: {
        countryFor(code) {
            const digits = String(code || '').replace(/\D/g, '');
            if (!digits) return null;
            // Same code as the one picked (USA and Canada share +1): keep the picked country.
            const current = COUNTRIES.find(x => x.code === this.iso);
            if (current && current.digits === digits) return current;
            return COUNTRIES.find(x => x.digits === digits) || null;
        },
        read(v) {
            const raw = String(v || '').trim();
            const digits = raw.replace(/\D/g, '');
            if (raw.startsWith('+') && digits) {
                const current = COUNTRIES.find(x => x.code === this.iso);
                const match = (current && digits.startsWith(current.digits) ? current : null)
                    || BY_LENGTH.find(c => digits.startsWith(c.digits));
                if (match) {
                    this.iso = match.code;
                    this.local = digits.slice(match.digits.length);
                    return;
                }
            }
            const def = this.countryFor(this.defaultCode);
            if (def && !this.iso) this.iso = def.code;
            this.local = digits.replace(/^0+/, '');
        },
        emit() {
            this.$emit('update:modelValue', this.value);
        },
        onCode(code) {
            this.iso = code;
            this.emit();
        },
        onNumber(e) {
            const typed = e.target.value;
            // A whole international number typed or pasted into the number box: split it into code and number.
            if (typed.trim().startsWith('+')) {
                this.read(typed);
            } else {
                this.local = typed.replace(/\D/g, '').slice(0, 15);
            }
            e.target.value = this.local;
            this.emit();
        },
        onPaste(e) {
            const text = (e.clipboardData && e.clipboardData.getData('text')) || '';
            if (!text.trim().startsWith('+')) return;
            e.preventDefault();
            this.read(text);
            this.emit();
        },
    },
};
</script>

<style>
/* Country code picker joined to the number box, one field in both themes. */
.phone-input { display: flex; align-items: stretch; min-width: 0; }
.phone-input__code { flex: 0 0 8.5rem; min-width: 0; }
.phone-input__code .app-select__field { border-top-right-radius: 0; border-bottom-right-radius: 0; }
.phone-input__number { flex: 1 1 auto; min-width: 0; border-top-left-radius: 0; border-bottom-left-radius: 0; margin-left: -1px; }
[dir="rtl"] .phone-input__code .app-select__field { border-radius: 0 var(--bs-border-radius) var(--bs-border-radius) 0; }
[dir="rtl"] .phone-input__number { border-radius: var(--bs-border-radius) 0 0 var(--bs-border-radius); margin-left: 0; margin-right: -1px; }
</style>
