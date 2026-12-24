<template>
    <div>
        <page-header :title="tr('videos_and_reels', 'Videos and Scroll & Shop')" :crumbs="[{ label: __('settings'), to: '/system_settings' }]" spacing="mb-4" />
        <div v-if="!loaded" class="card"><div class="card-body text-center py-5"><b-spinner small /></div></div>
        <form v-else novalidate @submit.prevent="save">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ tr('product_videos', 'Product videos') }}</h5>
                    <p class="vs-desc">{{ tr('product_videos_desc', 'Sellers and admins add videos on the product page; the apps and website show them in the product image slider.') }}</p>
                </div>
                <div class="card-body">
                    <div class="vs-row"><label for="pv_en"><b>{{ tr('enable', 'Enable') }}</b></label>
                        <div class="form-check form-switch m-0"><input id="pv_en" class="form-check-input" type="checkbox" role="switch" v-model="video.enabled" :true-value="1" :false-value="0" :disabled="!canEdit"></div></div>
                    <template v-if="video.enabled">
                        <div class="vs-row"><label for="pv_size">{{ tr('max_video_size_mb', 'Largest video (MB)') }}</label>
                            <input id="pv_size" type="number" min="1" max="500" class="form-control vs-num" v-model.number="video.max_size_mb" :disabled="!canEdit"></div>
                        <div class="vs-row"><label for="pv_dur">{{ tr('max_video_duration', 'Longest video (seconds)') }}</label>
                            <input id="pv_dur" type="number" min="5" max="600" class="form-control vs-num" v-model.number="video.max_duration" :disabled="!canEdit"></div>
                        <div class="vs-row"><label for="pv_count">{{ tr('max_videos_per_product', 'Videos per product') }}</label>
                            <input id="pv_count" type="number" min="1" max="10" class="form-control vs-num" v-model.number="video.max_videos" :disabled="!canEdit"></div>
                        <div class="vs-row"><span id="pv_fmt_l">{{ tr('video_formats', 'Formats') }}</span>
                            <span class="vs-checks" role="group" aria-labelledby="pv_fmt_l">
                                <label v-for="f in ['mp4', 'webm', 'mov']" :key="f" class="form-check form-check-inline m-0">
                                    <input class="form-check-input" type="checkbox" :value="f" v-model="video.formats" :disabled="!canEdit"><span class="form-check-label">{{ f.toUpperCase() }}</span>
                                </label>
                            </span></div>
                    </template>
                    <p v-if="tooBig" class="vs-note"><i class="bi bi-info-circle"></i>{{ tr('server_upload_limit_note', 'This server accepts uploads up to :mb MB (PHP upload_max_filesize / post_max_size). Larger videos are refused until it is raised.').replace(':mb', serverLimit) }}</p>
                    <p class="vs-note"><i class="bi bi-hdd"></i>{{ tr('video_storage_note', 'Videos are stored like images: on this server, or in your external storage (S3, R2, Spaces, Wasabi, MinIO) when it is on in Storage settings.') }}</p>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">{{ tr('reels', 'Scroll & Shop') }}</h5>
                    <p class="vs-desc">{{ tr('reels_settings_desc', 'Sellers post short videos with their products attached; customers watch, like and report them. Set it up for each module.') }}</p>
                </div>
                <div class="card-body">
                    <div class="vs-modules" role="tablist">
                        <button v-for="m in modules" :key="m.id" type="button" role="tab" :aria-selected="moduleId === m.id ? 'true' : 'false'"
                            :class="{ 'is-active': moduleId === m.id }" @click="moduleId = m.id">
                            {{ m.name }}<span class="vs-dot" :class="{ on: m.settings.enabled }" :aria-label="m.settings.enabled ? tr('on', 'On') : tr('off', 'Off')"></span>
                        </button>
                    </div>
                    <template v-if="current">
                        <div class="vs-row"><label :for="'rl_en' + current.id"><b>{{ tr('enable_reels_for', 'Scroll & Shop in :module').replace(':module', current.name) }}</b></label>
                            <div class="form-check form-switch m-0"><input :id="'rl_en' + current.id" class="form-check-input" type="checkbox" role="switch" v-model="current.settings.enabled" :true-value="1" :false-value="0" :disabled="!canEdit"></div></div>
                        <template v-if="current.settings.enabled">
                            <div class="vs-row"><span :id="'rl_ratio_l' + current.id">{{ tr('aspect_ratio', 'Aspect ratio') }}<small>{{ tr('aspect_ratio_help', 'How the Scroll & Shop player is shaped in the apps and website.') }}</small></span>
                                <span class="vs-ratios" role="radiogroup" :aria-labelledby="'rl_ratio_l' + current.id">
                                    <button v-for="r in ratios" :key="r" type="button" role="radio" :aria-checked="current.settings.aspect_ratio === r ? 'true' : 'false'"
                                        :class="{ on: current.settings.aspect_ratio === r }" :disabled="!canEdit" @click="current.settings.aspect_ratio = r">
                                        <span class="vs-ratio-box" :style="ratioBox(r)"></span>{{ r }}
                                    </button>
                                </span></div>
                            <div class="vs-row"><label :for="'rl_strict' + current.id">{{ tr('reject_other_ratios', 'Refuse videos of another shape') }}<small>{{ tr('reject_other_ratios_help', 'Off: any shape is accepted and shown fitted inside the player.') }}</small></label>
                                <div class="form-check form-switch m-0"><input :id="'rl_strict' + current.id" class="form-check-input" type="checkbox" role="switch" v-model="current.settings.strict_ratio" :true-value="1" :false-value="0" :disabled="!canEdit"></div></div>
                            <div class="vs-row"><label :for="'rl_size' + current.id">{{ tr('max_video_size_mb', 'Largest video (MB)') }}</label>
                                <input :id="'rl_size' + current.id" type="number" min="1" max="500" class="form-control vs-num" v-model.number="current.settings.max_size_mb" :disabled="!canEdit"></div>
                            <div class="vs-row"><label :for="'rl_dur' + current.id">{{ tr('max_video_duration', 'Longest video (seconds)') }}</label>
                                <input :id="'rl_dur' + current.id" type="number" min="5" max="600" class="form-control vs-num" v-model.number="current.settings.max_duration" :disabled="!canEdit"></div>
                            <div class="vs-row"><label :for="'rl_prod' + current.id">{{ tr('max_products_per_reel', 'Products per video') }}<small>{{ tr('max_products_per_reel_help', 'The feed shows the first 3; "View all" opens the full list.') }}</small></label>
                                <input :id="'rl_prod' + current.id" type="number" min="1" max="50" class="form-control vs-num" v-model.number="current.settings.max_products" :disabled="!canEdit"></div>
                            <div class="vs-row"><label :for="'rl_hide' + current.id">{{ tr('auto_hide_after_reports', 'Hide a video after this many open reports (0 = never)') }}<small>{{ tr('auto_hide_after_reports_help', 'It stays hidden until you handle the reports; the seller is not told until you disable or delete it.') }}</small></label>
                                <input :id="'rl_hide' + current.id" type="number" min="0" max="1000" class="form-control vs-num" v-model.number="current.settings.auto_hide_reports" :disabled="!canEdit"></div>
                        </template>
                    </template>
                </div>
            </div>

            <div v-if="canEdit" class="d-flex justify-content-end">
                <b-button type="submit" variant="primary" :disabled="saving"><b-spinner v-if="saving" small /><i v-else class="bi bi-check2"></i> {{ __('save', 'Save') }}</b-button>
            </div>
        </form>
    </div>
</template>

<script>
import axios from 'axios';

export default {
    name: 'VideoSettings',
    data() { return { loaded: false, saving: false, video: {}, modules: [], ratios: [], serverLimit: 0, moduleId: null }; },
    computed: {
        canEdit() { return this.$can ? this.$can('manage_reels') : true; },
        current() { return this.modules.find(m => m.id === this.moduleId) || null; },
        tooBig() {
            const max = Math.max(this.video.enabled ? this.video.max_size_mb : 0, ...this.modules.filter(m => m.settings.enabled).map(m => m.settings.max_size_mb));
            return this.serverLimit && max > this.serverLimit;
        },
    },
    created() { this.load(); },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        ratioBox(r) { const [w, h] = r.split(':').map(Number); const s = 18 / Math.max(w, h); return { width: Math.round(w * s) + 'px', height: Math.round(h * s) + 'px' }; },
        load() {
            axios.get(this.$apiUrl + '/reels/settings').then(({ data }) => {
                if (data.status !== 1) { this.showError(data.message); return; }
                this.video = data.data.product_video; this.modules = data.data.modules; this.ratios = data.data.ratios; this.serverLimit = data.data.server_limit_mb;
                const active = Number(localStorage.getItem('active_module_id'));
                this.moduleId = (this.modules.find(m => m.id === active) || this.modules[0] || {}).id || null;
                this.loaded = true;
            }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong')));
        },
        save() {
            if (this.video.enabled && !this.video.formats.length) { this.showError(this.tr('choose_a_video_format', 'Choose at least one video format.')); return; }
            this.saving = true;
            axios.post(this.$apiUrl + '/reels/settings', { product_video: this.video, modules: this.modules.map(m => ({ id: m.id, settings: m.settings })) })
                .then(({ data }) => { if (data.status === 1) { this.showMessage('success', data.message); this.load(); } else this.showError(data.message); })
                .catch(e => this.showError((e.response && e.response.data && e.response.data.message) || this.tr('something_went_wrong', 'Something went wrong')))
                .finally(() => { this.saving = false; });
        },
    },
};
</script>

<style scoped>
.vs-desc { color: var(--ui-text-muted); font-size: 0.82rem; margin: 4px 0 0; }
.vs-row { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 10px 0; border-bottom: 1px solid var(--ui-border); }
.vs-row:last-child { border-bottom: 0; }
.vs-row label, .vs-row > span:first-child { margin: 0; display: grid; color: var(--ui-text); }
.vs-row b { color: var(--ui-heading); font-weight: 600; }
.vs-row small { color: var(--ui-text-muted); font-size: 0.78rem; }
.vs-num { width: 130px; flex-shrink: 0; }
.vs-checks { display: inline-flex; gap: 18px; flex-wrap: wrap; }
/* Box and its name side by side, centred (the global .form-check float/offset put the name below the box) */
.vs-checks .form-check { display: inline-flex; align-items: center; gap: 6px; min-height: 0; padding: 0; cursor: pointer; }
.vs-checks .form-check-input { float: none; flex: none; margin: 0; }
.vs-checks .form-check-label { line-height: 1; margin: 0; }
.vs-note { display: flex; align-items: center; gap: 8px; margin: 12px 0 0; padding: 10px 12px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 8px); background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.85rem; }
.vs-note > i { flex: none; display: inline-flex; font-size: 1rem; line-height: 1; }
.vs-note > i::before { vertical-align: 0; }
.vs-modules { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; padding-bottom: 12px; border-bottom: 1px solid var(--ui-border); }
.vs-modules button { display: inline-flex; align-items: center; gap: 8px; border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text); border-radius: 999px; padding: 5px 14px; font-size: 0.875rem; }
.vs-modules button:hover:not(.is-active) { background: var(--ui-surface-muted); }
.vs-modules button.is-active { background: var(--ui-primary-soft); color: var(--ui-heading); font-weight: 600; border-color: var(--theme-primary-500); }
.vs-modules button:focus-visible, .vs-ratios button:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.vs-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--ui-border-strong); }
.vs-dot.on { background: var(--theme-success-500); }
.vs-ratios { display: inline-flex; flex-wrap: wrap; gap: 6px; }
.vs-ratios button { display: inline-flex; align-items: center; gap: 8px; border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text); border-radius: 8px; padding: 5px 10px; font-size: 0.82rem; }
.vs-ratios button:hover:not(:disabled):not(.on) { background: var(--ui-surface-muted); }
.vs-ratios button.on { background: var(--ui-primary-soft); color: var(--ui-heading); font-weight: 600; box-shadow: inset 0 0 0 1px var(--theme-primary-500); }
.vs-ratio-box { display: inline-block; border: 1.5px solid currentColor; border-radius: 2px; }
.card { margin-bottom: 14px; }
@media (max-width: 575.98px) { .vs-row { flex-wrap: wrap; } .vs-num { width: 100%; } }
</style>
