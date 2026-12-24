<template>
    <div class="osn">
        <form v-if="canWrite" class="osn-form" @submit.prevent="add">
            <label class="visually-hidden" :for="inputId">{{ __('staff_note', 'Staff note') }}</label>
            <textarea :id="inputId" v-model="draft" class="form-control osn-input" rows="3" :maxlength="max"
                :placeholder="__('staff_note_placeholder', 'Add an internal note (customers never see it)')"
                :disabled="saving" @keydown.ctrl.enter.prevent="add" @keydown.meta.enter.prevent="add"></textarea>
            <div class="osn-form-foot">
                <span class="osn-hint">
                    <span v-if="draft.length > max - 200" :class="{ 'osn-hint--warn': draft.length >= max }">{{ draft.length }}/{{ max }} · </span>
                    {{ isMac ? '⌘' : 'Ctrl' }}+Enter
                </span>
                <button type="submit" class="btn btn-primary btn-sm osn-add" :disabled="saving || !draft.trim()">
                    <b-spinner v-if="saving" small></b-spinner>
                    <i v-else class="bi bi-plus" aria-hidden="true"></i>
                    {{ __('add_note', 'Add note') }}
                </button>
            </div>
        </form>

        <div v-if="loading && !notes.length" class="osn-loading" role="status">
            <b-spinner small></b-spinner> {{ __('loading', 'Loading...') }}
        </div>
        <p v-else-if="error" class="osn-error mb-0" role="alert">
            {{ error }}
            <button type="button" class="btn btn-link btn-sm p-0 ms-1" @click="load">{{ __('retry', 'Retry') }}</button>
        </p>
        <empty-state v-else-if="!notes.length" compact icon="journal-text"
            :title="__('no_staff_notes', 'No staff notes yet')"
            :text="__('staff_notes_hint', 'Notes are only visible to your team.')" />
        <ul v-else class="osn-list">
            <li v-for="n in notes" :key="n.id" class="osn-item">
                <div class="osn-item-head">
                    <span class="osn-author"><bdi>{{ n.author_name }}</bdi></span>
                    <span v-if="n.panel === 'seller' && n.store_name" class="osn-store" :title="__('seller_note', 'Seller note')">
                        <i class="bi bi-shop" aria-hidden="true"></i> <bdi>{{ n.store_name }}</bdi>
                    </span>
                    <time class="osn-time" :datetime="n.created_at" :title="n.created_at_text">{{ ago(n.created_at) }}</time>
                    <button v-if="n.can_delete" type="button" class="osn-del" :title="__('delete', 'Delete')"
                        :aria-label="__('delete_note', 'Delete note')" @click="remove(n)">
                        <i class="bi bi-trash" aria-hidden="true"></i>
                    </button>
                </div>
                <p class="osn-text mb-0">{{ n.note }}</p>
            </li>
        </ul>
    </div>
</template>

<script>
import axios from 'axios';
import { undoableDelete } from '../../utils/undoDelete';
import { relativeTime } from './relativeTime';

let uid = 0;

/** Internal staff notes of one order (admin or seller panel). Loads when mounted. */
export default {
    name: 'OrderStaffNotes',
    props: {
        orderId: { type: [Number, String], required: true },
        seller: { type: Boolean, default: false },
        canWrite: { type: Boolean, default: false },
    },
    emits: ['count'],
    data() {
        return {
            notes: [],
            draft: '',
            loading: false,
            saving: false,
            error: '',
            max: 2000,
            inputId: 'osn-input-' + (++uid),
            isMac: typeof navigator !== 'undefined' && /Mac|iP(hone|ad)/.test(navigator.platform || ''),
            tick: 0,
            timer: null,
        };
    },
    computed: {
        base() {
            return this.$apiUrl + (this.seller ? '/seller/order_staff_notes' : '/order_staff_notes');
        },
    },
    watch: {
        orderId() { this.load(); },
        notes(v) { this.$emit('count', v.length); },
    },
    mounted() {
        this.load();
        // Refresh the "x minutes ago" texts once a minute.
        this.timer = setInterval(() => { this.tick++; }, 60000);
    },
    beforeUnmount() {
        clearInterval(this.timer);
    },
    methods: {
        ago(iso) {
            void this.tick;
            return relativeTime(iso);
        },
        load() {
            if (!this.orderId) return;
            this.loading = true;
            this.error = '';
            axios.get(this.base, { params: { order_id: this.orderId } })
                .then(res => {
                    if (res.data.status === 1) this.notes = res.data.data || [];
                    else this.error = res.data.message || this.__('something_went_wrong', 'Something went wrong!');
                })
                .catch(() => { this.error = this.__('something_went_wrong', 'Something went wrong!'); })
                .finally(() => { this.loading = false; });
        },
        add() {
            const note = this.draft.trim();
            if (!note || this.saving) return;
            this.saving = true;
            axios.post(this.base + '/save', { order_id: this.orderId, note })
                .then(res => {
                    if (res.data.status === 1) {
                        this.notes = [res.data.data, ...this.notes];
                        this.draft = '';
                    } else {
                        this.showError(res.data.message);
                    }
                })
                .catch(() => this.showError(this.__('something_went_wrong', 'Something went wrong!')))
                .finally(() => { this.saving = false; });
        },
        remove(n) {
            undoableDelete({
                message: this.__('note_deleted', 'Note deleted'),
                hide: () => { this.notes = this.notes.filter(x => x.id !== n.id); },
                restore: () => { this.load(); },
                commit: () => axios.post(this.base + '/delete', { id: n.id }),
            });
        },
    },
};
</script>

<style scoped>
.osn-form {
    margin-bottom: 16px;
}

.osn-input {
    resize: vertical;
    min-height: 72px;
    font-size: 13px;
    background: var(--ui-surface);
    color: var(--ui-text);
    border: 1px solid var(--ui-border-strong);
    border-radius: var(--ui-radius);
}

.osn-input:focus {
    border-color: var(--theme-primary-500);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-primary-500) 18%, transparent);
}

.osn-form-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-top: 8px;
}

.osn-hint {
    font-size: 12px;
    color: var(--ui-text-muted);
}

.osn-hint--warn {
    color: var(--theme-error-500);
}

.osn-add {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: #fff;
}

.osn-loading,
.osn-error {
    font-size: 13px;
    color: var(--ui-text-muted);
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 0;
}

.osn-error {
    color: var(--theme-error-500);
}

.osn-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
    max-height: 420px;
    overflow-y: auto;
}

.osn-item {
    padding: 10px 12px;
    border: 1px solid var(--ui-border);
    border-radius: var(--ui-radius);
    background: var(--ui-surface-muted);
    text-align: start;
}

.osn-item-head {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 4px 8px;
    margin-bottom: 4px;
    font-size: 12px;
}

.osn-author {
    font-weight: 600;
    color: var(--ui-heading);
}

.osn-store {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 1px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 600;
    color: var(--theme-info-500);
    background: color-mix(in srgb, var(--theme-info-500) 12%, transparent);
    border: 1px solid color-mix(in srgb, var(--theme-info-500) 35%, transparent);
}

.osn-time {
    color: var(--ui-text-muted);
}

.osn-del {
    margin-inline-start: auto;
    width: 26px;
    height: 26px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid transparent;
    border-radius: var(--ui-radius-sm);
    background: transparent;
    color: var(--ui-text-muted);
    cursor: pointer;
}

.osn-del:hover,
.osn-del:focus-visible {
    color: var(--theme-error-500);
    border-color: color-mix(in srgb, var(--theme-error-500) 35%, transparent);
    background: color-mix(in srgb, var(--theme-error-500) 10%, transparent);
    outline: none;
}

.osn-text {
    font-size: 13px;
    line-height: 20px;
    color: var(--ui-text);
    white-space: pre-wrap;
    word-break: break-word;
}
</style>
