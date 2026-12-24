import { readOrderFilter, writeOrderFilter } from './OrderFilterStorage';

/**
 * On going / Completed / All chips for the admin order lists (Orders.vue, SelfPickupOrders.vue), like the return
 * requests list. Sent to the admin list API as `stage` (ongoing | completed | '' = all); "Completed" means a final
 * status (Delivered, Cancelled, Returned, Picked up). On going is the default.
 *
 * The page needs: data `status`, `currentPage`, methods saveFilters() and getOrders(), and calls
 *   loadStage(storageKey) in loadFilter() and saveStage() in saveFilters().
 * Template:
 *   <status-filter-chips :options="stageChips" :model-value="stage" :label="..." @update:model-value="setStage" />
 *
 * A specific status (tile or Status filter) and a stage do not mix: picking a status shows it under "All", picking a
 * stage clears the status.
 */
export const STAGE_DEFAULT = 'ongoing';

export default {
    data() {
        return { stage: STAGE_DEFAULT, stageStorageKey: 'orderStageFilter' };
    },
    computed: {
        stageChips() {
            return [
                { value: 'ongoing', label: this.__('on_going', 'On going'), tone: 'warn' },
                { value: 'completed', label: this.__('completed', 'Completed'), tone: 'success' },
                { value: '', label: this.__('all', 'All') },
            ];
        },
    },
    watch: {
        // A status picked from a tile or the Status filter: show it across every stage.
        status(value) {
            if (value !== '' && value !== null && value !== undefined && this.stage !== '') this.stage = '';
        },
    },
    methods: {
        setStage(value) {
            const next = value || '';
            if (next === this.stage && !this.status) return;
            this.stage = next;
            this.status = '';
            this.saveFilters();
            if (this.currentPage !== 1) {
                this.currentPage = 1; // the page watcher reloads
            } else {
                this.getOrders();
            }
        },
        loadStage(storageKey) {
            if (storageKey) this.stageStorageKey = storageKey;
            const saved = readOrderFilter(this.stageStorageKey);
            // Nothing stored yet: On going. A stored '' (All) is kept.
            this.stage = saved === null || saved === undefined ? STAGE_DEFAULT : String(saved);
            if (!['ongoing', 'completed', ''].includes(this.stage)) this.stage = STAGE_DEFAULT;
        },
        saveStage() {
            writeOrderFilter(this.stageStorageKey, this.stage);
        },
    },
};
