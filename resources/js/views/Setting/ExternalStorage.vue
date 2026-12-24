<template>
    <div class="external-storage-page">
        <page-header :title="tr('external_storage', 'External Storage')"
            :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
        <section class="section">
            <form @submit.prevent="save">
                <div class="card settings-section-card">
                    <div class="card-header">
                        <h4 class="card-title float-none">
                            {{ tr('external_storage', 'External Storage') }}
                            <span class="badge ms-2 align-middle" :class="saved_enabled ? 'bg-success' : 'bg-secondary'">
                                {{ saved_enabled ? tr('active', 'Active') : tr('inactive', 'Inactive') }}
                            </span>
                        </h4>
                        <p class="settings-card-desc">{{ tr('external_storage_desc', 'Store uploaded images and files in an S3-compatible bucket instead of this server.') }}</p>
                    </div>
                    <div class="card-body">
                        <div class="settings-group">
                            <h6 class="settings-group-title">{{ tr('storage_location', 'Where to store uploads') }}</h6>
                            <div class="es-tabs" role="radiogroup" :aria-label="tr('storage_location', 'Where to store uploads')">
                                <button v-for="p in providerOptions" :key="p.value" type="button" class="es-tab"
                                    :class="{ on: choice === p.value }" role="radio"
                                    :aria-checked="choice === p.value ? 'true' : 'false'" @click="selectProvider(p.value)">
                                    <i v-if="choice === p.value" class="fa fa-check" aria-hidden="true"></i>{{ p.label }}
                                </button>
                            </div>
                            <p class="settings-help">{{ providerHint }}</p>

                            <!-- Where to sign up and how to get the bucket details and keys, per provider -->
                            <div v-if="providerGuide" class="es-guide">
                                <div class="es-guide__head">
                                    <span class="es-guide__title"><i class="fa fa-key me-2" aria-hidden="true"></i>{{ tr('es_guide_title', 'How to get these details') }}</span>
                                    <span class="es-guide__links">
                                        <a v-for="l in providerGuide.links" :key="l.url" :href="l.url" target="_blank" rel="noopener noreferrer" class="es-guide__link">
                                            {{ l.label }}<i class="fa fa-external-link-alt ms-1" aria-hidden="true"></i>
                                        </a>
                                    </span>
                                </div>
                                <ol class="es-guide__steps">
                                    <li v-for="(st, i) in providerGuide.steps" :key="i">{{ st }}</li>
                                </ol>
                            </div>
                        </div>

                        <template v-if="!isLocal">
                        <div class="settings-group">
                            <h6 class="settings-group-title">{{ tr('bucket_and_credentials', 'Bucket & credentials') }}</h6>
                            <div class="row">
                                <div class="col-12 col-md-6 form-group">
                                    <label for="es_bucket">{{ tr('bucket', 'Bucket') }} <span class="text-danger">*</span></label>
                                    <input id="es_bucket" type="text" class="form-control" v-model="form.bucket" required>
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="es_region">{{ tr('region', 'Region') }}</label>
                                    <input id="es_region" type="text" class="form-control" v-model="form.region" :placeholder="form.provider === 'r2' ? 'auto' : 'us-east-1'">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="es_key">{{ tr('access_key', 'Access key') }} <span class="text-danger">*</span></label>
                                    <input id="es_key" type="text" class="form-control" v-model="form.key" autocomplete="off" required>
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="es_secret">{{ tr('secret_key', 'Secret key') }} <span class="text-danger" v-if="!has_secret">*</span></label>
                                    <input id="es_secret" type="password" class="form-control" v-model="form.secret" autocomplete="new-password"
                                        :placeholder="has_secret ? tr('secret_saved_leave_blank', 'Saved. Leave blank to keep it.') : ''" :required="!has_secret">
                                </div>
                                <div class="col-12 form-group" v-if="form.provider !== 's3'">
                                    <label for="es_endpoint">{{ tr('endpoint', 'Endpoint') }} <span class="text-danger">*</span></label>
                                    <input id="es_endpoint" type="url" class="form-control" v-model="form.endpoint" :placeholder="endpointPlaceholder" required>
                                </div>
                            </div>
                        </div>

                        <div class="settings-group">
                            <h6 class="settings-group-title">{{ tr('public_access', 'Public access') }}</h6>
                            <div class="row">
                                <div class="col-12 form-group">
                                    <label for="es_url">{{ tr('public_url', 'Public URL / CDN') }} <small class="text-muted">({{ tr('optional', 'optional') }})</small></label>
                                    <input id="es_url" type="url" class="form-control" v-model="form.url" placeholder="https://cdn.example.com">
                                    <small class="settings-help">{{ tr('external_storage_url_help', 'Base address the images are loaded from. The bucket must allow public reads. Leave blank to use the bucket address.') }}</small>
                                </div>
                                <div class="col-12 form-group" v-if="form.provider === 'minio'">
                                    <div class="form-check">
                                        <input class="form-check-input" id="es_path" type="checkbox" :true-value="1" :false-value="0" v-model="form.path_style">
                                        <label class="form-check-label" for="es_path">{{ tr('path_style_endpoint', 'Use path-style endpoint (MinIO)') }}</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        </template>

                        <div class="alert alert-warning" v-if="saved_enabled && !synced">
                            {{ tr('external_storage_sync_note', 'Existing local files are still served from this server. To move them to the bucket run:') }}
                            <code>php artisan media:sync-to-external</code>
                        </div>
                        <div class="alert alert-success" v-else-if="saved_enabled && synced">
                            {{ tr('external_storage_synced', 'All local files are copied to the bucket.') }}
                        </div>

                        <div class="settings-actions">
                            <b-button v-if="!isLocal" type="button" variant="outline-primary" :disabled="isLoading || isTesting" @click="testConnection">
                                {{ tr('test_connection', 'Test connection') }}
                                <b-spinner v-if="isTesting" small :label="__('spinning', 'Spinning')"></b-spinner>
                            </b-button>
                            <b-button type="submit" variant="primary" :disabled="isLoading || isTesting">
                                {{ __('update') }}
                                <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
                            </b-button>
                        </div>
                    </div>
                </div>
            </form>
        </section>
    </div>
</template>

<script>
import axios from "axios";

export default {
    data() {
        return {
            isLoading: false,
            isTesting: false,
            providers: [
                { value: 'local', label: '' }, // label from providerOptions (translated)
                { value: 's3', label: 'Amazon S3' },
                { value: 'r2', label: 'Cloudflare R2' },
                { value: 'spaces', label: 'DigitalOcean Spaces' },
                { value: 'minio', label: __('minio_other', 'MinIO / other') },
            ],
            has_secret: false,
            synced: false,
            saved_enabled: false,
            form: {
                enabled: 0, provider: 's3', key: '', secret: '', region: '',
                bucket: '', endpoint: '', url: '', path_style: 0,
            },
        };
    },
    created() {
        this.load();
    },
    computed: {
        // Local storage is "external storage off"; any other choice is the bucket provider and switches it on.
        isLocal() { return Number(this.form.enabled) !== 1; },
        choice() { return this.isLocal ? 'local' : this.form.provider; },
        providerOptions() {
            return this.providers.map(p => p.value === 'local' ? { ...p, label: this.tr('local_storage', 'Local (this server)') } : p);
        },
        providerHint() {
            if (this.isLocal) return this.tr('provider_hint_local', 'Files are saved on this server (storage/app/public). No bucket or keys are needed.');
            return {
                s3: this.tr('provider_hint_s3', 'Create the bucket, allow public reads, and use an IAM access key. Endpoint is not needed.'),
                r2: this.tr('provider_hint_r2', 'Use region "auto", the account endpoint, and the r2.dev or custom domain as Public URL.'),
                spaces: this.tr('provider_hint_spaces', 'Use the region endpoint of your Space, e.g. https://blr1.digitaloceanspaces.com.'),
                minio: this.tr('provider_hint_minio', 'Self-hosted or any S3-compatible service. Path-style addressing is turned on.'),
            }[this.form.provider];
        },
        // Sign-up / console links and short steps to get the bucket details and keys for each cloud provider.
        providerGuide() {
            if (this.isLocal) return null;
            const t = (k, f) => this.tr(k, f);
            return {
                s3: {
                    links: [
                        { label: t('es_link_s3_signup', 'Create AWS account'), url: 'https://aws.amazon.com/s3/' },
                        { label: t('es_link_s3_bucket', 'Create a bucket'), url: 'https://docs.aws.amazon.com/AmazonS3/latest/userguide/create-bucket-overview.html' },
                        { label: t('es_link_s3_keys', 'Access keys guide'), url: 'https://docs.aws.amazon.com/IAM/latest/UserGuide/id_credentials_access-keys.html' },
                    ],
                    steps: [
                        t('es_s3_1', 'Sign in to the AWS console, open S3 and create a bucket in the region closest to your customers (for example ap-south-1).'),
                        t('es_s3_2', 'In the bucket\'s Permissions tab, turn off "Block all public access" and add a bucket policy that allows public read (s3:GetObject), so images can load in the apps.'),
                        t('es_s3_3', 'Open IAM → Users → Create user, give it access to this bucket (put, get, delete and list objects), then Security credentials → Create access key.'),
                        t('es_s3_4', 'Copy the Access key and Secret key (the secret is shown only once) and enter them here with the bucket name and region. No endpoint is needed.'),
                    ],
                },
                r2: {
                    links: [
                        { label: t('es_link_r2_signup', 'Cloudflare R2 sign-up'), url: 'https://www.cloudflare.com/developer-platform/products/r2/' },
                        { label: t('es_link_r2_public', 'Make a bucket public'), url: 'https://developers.cloudflare.com/r2/buckets/public-buckets/' },
                        { label: t('es_link_r2_keys', 'API tokens guide'), url: 'https://developers.cloudflare.com/r2/api/tokens/' },
                    ],
                    steps: [
                        t('es_r2_1', 'In the Cloudflare dashboard open R2 Object Storage, enable R2 for your account and create a bucket.'),
                        t('es_r2_2', 'In the bucket\'s Settings, allow public access through the r2.dev address or connect your own domain; use that address as the Public URL below.'),
                        t('es_r2_3', 'Go to R2 → Manage API tokens → Create API token with "Object Read & Write" for this bucket, and copy the Access Key ID and Secret Access Key.'),
                        t('es_r2_4', 'Enter the endpoint https://<account-id>.r2.cloudflarestorage.com (shown with the token) and use "auto" as the region.'),
                    ],
                },
                spaces: {
                    links: [
                        { label: t('es_link_spaces_signup', 'DigitalOcean sign-up'), url: 'https://www.digitalocean.com/products/spaces' },
                        { label: t('es_link_spaces_create', 'Create a Space'), url: 'https://docs.digitalocean.com/products/spaces/how-to/create/' },
                        { label: t('es_link_spaces_keys', 'Access keys guide'), url: 'https://docs.digitalocean.com/products/spaces/how-to/manage-access/' },
                    ],
                    steps: [
                        t('es_spaces_1', 'In the DigitalOcean control panel create a Space (this is the bucket) in a datacenter near your customers, for example BLR1.'),
                        t('es_spaces_2', 'Open Spaces Object Storage → Access Keys → Create access key, and copy the Access key and Secret key (the secret is shown only once).'),
                        t('es_spaces_3', 'Enter the Space name as Bucket, the region code (for example blr1) as Region, and https://blr1.digitaloceanspaces.com as Endpoint.'),
                        t('es_spaces_4', 'For the Public URL use the Space address or its CDN address, for example https://<space>.blr1.cdn.digitaloceanspaces.com.'),
                    ],
                },
                minio: {
                    links: [
                        { label: t('es_link_minio_site', 'MinIO website'), url: 'https://min.io/' },
                        { label: t('es_link_minio_docs', 'Install guide'), url: 'https://min.io/docs/minio/linux/index.html' },
                        { label: t('es_link_minio_keys', 'Users & access keys'), url: 'https://min.io/docs/minio/linux/administration/identity-access-management/minio-user-management.html' },
                    ],
                    steps: [
                        t('es_minio_1', 'Run a MinIO server (or another S3-compatible service) that this server can reach over HTTPS.'),
                        t('es_minio_2', 'In the MinIO console create a bucket and set its access policy so files can be read publicly.'),
                        t('es_minio_3', 'Under Access Keys create a new key and copy the Access key and Secret key.'),
                        t('es_minio_4', 'Enter your server address (for example https://minio.example.com) as Endpoint; path-style addressing is turned on automatically.'),
                    ],
                },
            }[this.form.provider] || null;
        },
        endpointPlaceholder() {
            return {
                r2: 'https://<account-id>.r2.cloudflarestorage.com',
                spaces: 'https://blr1.digitaloceanspaces.com',
                minio: 'https://minio.example.com',
            }[this.form.provider] || 'https://...';
        },
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        selectProvider(value) {
            if (value === 'local') { this.form.enabled = 0; return; }
            this.form.enabled = 1;
            this.form.provider = value;
            this.providerChanged();
        },
        providerChanged() {
            // MinIO needs path-style addressing; the others use virtual-host style.
            this.form.path_style = this.form.provider === 'minio' ? 1 : 0;
            if (this.form.provider === 'r2' && !this.form.region) this.form.region = 'auto';
        },
        load() {
            axios.get(this.$apiUrl + '/external_storage').then((res) => {
                const d = res.data.data;
                if (!d) return;
                this.form.enabled = d.enabled;
                this.saved_enabled = d.enabled == 1;
                this.form.provider = d.provider;
                this.form.key = d.key;
                this.form.region = d.region;
                this.form.bucket = d.bucket;
                this.form.endpoint = d.endpoint;
                this.form.url = d.url;
                this.form.path_style = d.path_style;
                this.form.secret = '';
                this.has_secret = d.has_secret;
                this.synced = d.synced == 1;
            });
        },
        payload() {
            const fd = new FormData();
            Object.keys(this.form).forEach((k) => fd.append(k, this.form[k] ?? ''));
            return fd;
        },
        testConnection() {
            this.isTesting = true;
            axios.post(this.$apiUrl + '/external_storage/test', this.payload()).then((res) => {
                res.data.status === 1 ? this.showMessage('success', res.data.message) : this.showError(res.data.message);
            }).catch(() => this.showError(this.__('something_went_wrong')))
              .finally(() => { this.isTesting = false; });
        },
        save() {
            this.isLoading = true;
            axios.post(this.$apiUrl + '/external_storage/save', this.payload()).then((res) => {
                if (res.data.status === 1) {
                    this.showMessage('success', res.data.message);
                    this.load();
                } else {
                    this.showError(res.data.message);
                }
            }).catch(() => this.showError(this.__('something_went_wrong')))
              .finally(() => { this.isLoading = false; });
        },
    },
};
</script>

<style scoped>
/* Provider set-up guide */
.es-guide { margin-top: 12px; padding: 14px 16px; border-radius: 10px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); }
.es-guide__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 12px; margin-bottom: 8px; }
.es-guide__title { font-weight: 700; font-size: 14px; color: var(--ui-heading, var(--ui-text)); }
.es-guide__title .fa-key { color: var(--theme-primary-500); }
.es-guide__links { display: flex; flex-wrap: wrap; gap: 6px; }
.es-guide__link {
    display: inline-flex; align-items: center; font-size: 12.5px; font-weight: 600; padding: 4px 10px; border-radius: 999px; text-decoration: none;
    border: 1px solid color-mix(in srgb, var(--theme-primary-500) 45%, transparent); background: var(--ui-surface);
}
body .es-guide .es-guide__link { color: var(--theme-primary-500) !important; }
.es-guide__link:hover { background: color-mix(in srgb, var(--theme-primary-500) 12%, transparent); }
.es-guide__link .fa-external-link-alt { font-size: 10px; }
.es-guide__steps { margin: 0; padding-left: 20px; display: grid; gap: 6px; font-size: 13px; color: var(--ui-text); }
.es-guide__steps li::marker { color: var(--theme-primary-500); font-weight: 700; }

/* Storage location: one segmented track with equal-width tabs (theme colours, no doubled borders) */
.es-tabs {
    display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 4px; padding: 4px;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border); border-radius: 12px;
}
.es-tab {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 40px; padding: 8px 12px;
    border: 1px solid transparent; border-radius: 9px; background: transparent; color: var(--ui-text-muted);
    font-size: 14px; font-weight: 600; line-height: 1.2; text-align: center; cursor: pointer; transition: background .15s, color .15s;
}
.es-tab:hover:not(.on) { background: var(--ui-surface); color: var(--ui-heading, var(--ui-text)); border-color: var(--ui-border); }
.es-tab:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.es-tab.on { background: var(--theme-primary-500); color: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, .15); }
.es-tab .fa-check { font-size: 12px; }
.es-tabs + .settings-help { margin-top: 8px; }
@media (max-width: 991.98px) { .es-tabs { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 575.98px) { .es-tabs { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
