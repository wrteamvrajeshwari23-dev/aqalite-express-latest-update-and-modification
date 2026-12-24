<template>
    <div class="realtime-settings-page">
        <page-header :title="tr('realtime_settings', 'Realtime Settings')"
            :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
        <section class="section">
            <form @submit.prevent="saveRecord">
                <div class="card settings-section-card">
                    <div class="card-header">
                        <h4 class="card-title float-none">{{ tr('realtime_settings', 'Realtime Settings') }}</h4>
                        <p class="settings-card-desc">{{ tr('realtime_settings_desc', 'Choose how realtime order-offer alerts reach delivery boys; only the selected driver is used.') }}</p>
                    </div>
                    <div class="card-body">
                        <div class="settings-group">
                            <h6 class="settings-group-title">{{ tr('realtime_driver', 'Realtime Driver') }} <span class="text-danger">*</span></h6>
                            <div class="btn-group btn-group-toggle segmented-toggle w-100" role="group" :aria-label="tr('realtime_driver', 'Realtime Driver')">
                                <button type="button" class="btn"
                                    :class="settings.broadcast_driver === 'reverb' ? 'btn-primary' : 'btn-outline-secondary'"
                                    :aria-pressed="settings.broadcast_driver === 'reverb'"
                                    @click="settings.broadcast_driver = 'reverb'">
                                    {{ tr('realtime_driver_reverb', 'Reverb (Self Hosted)') }}
                                </button>
                                <button type="button" class="btn"
                                    :class="settings.broadcast_driver === 'pusher' ? 'btn-primary' : 'btn-outline-secondary'"
                                    :aria-pressed="settings.broadcast_driver === 'pusher'"
                                    @click="settings.broadcast_driver = 'pusher'">
                                    {{ tr('realtime_driver_pusher', 'Pusher (Cloud)') }}
                                </button>
                            </div>
                        </div>

                        <div class="settings-group" v-if="settings.broadcast_driver === 'pusher'">
                            <h6 class="settings-group-title">{{ tr('pusher_credentials', 'Pusher Credentials') }}</h6>
                            <p class="settings-help mb-2">{{ tr('pusher_credentials_help', 'Get these from your Pusher Channels app under "App Keys".') }}</p>
                            <div class="row">
                                <div class="col-12 col-md-6 form-group">
                                    <label for="pusher_app_id">{{ tr('app_id', 'App ID') }}</label>
                                    <input id="pusher_app_id" type="text" class="form-control" v-model="settings.pusher_app_id">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="pusher_app_key">{{ tr('app_key', 'App Key') }}</label>
                                    <input id="pusher_app_key" type="text" class="form-control" v-model="settings.pusher_app_key">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="pusher_app_secret">{{ tr('app_secret', 'App Secret') }}</label>
                                    <input id="pusher_app_secret" type="password" class="form-control" v-model="settings.pusher_app_secret">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="pusher_app_cluster">{{ tr('pusher_cluster', 'Cluster') }}</label>
                                    <input id="pusher_app_cluster" type="text" class="form-control" v-model="settings.pusher_app_cluster">
                                </div>
                            </div>
                        </div>

                        <div class="settings-group" v-else>
                            <h6 class="settings-group-title">{{ tr('reverb_credentials', 'Reverb Credentials') }}</h6>
                            <p class="settings-help mb-2">
                                {{ tr('reverb_credentials_help', 'Reverb runs as its own process on your server and needs the laravel/reverb Composer package. Start it with:') }}
                                <code>php artisan reverb:start</code>
                            </p>
                            <div class="row">
                                <div class="col-12 col-md-6 form-group">
                                    <label for="reverb_app_id">{{ tr('app_id', 'App ID') }}</label>
                                    <input id="reverb_app_id" type="text" class="form-control" v-model="settings.reverb_app_id">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="reverb_app_key">{{ tr('app_key', 'App Key') }}</label>
                                    <input id="reverb_app_key" type="text" class="form-control" v-model="settings.reverb_app_key">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="reverb_app_secret">{{ tr('app_secret', 'App Secret') }}</label>
                                    <input id="reverb_app_secret" type="password" class="form-control" v-model="settings.reverb_app_secret">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="reverb_host">{{ tr('reverb_host', 'Host') }}</label>
                                    <input id="reverb_host" type="text" class="form-control" v-model="settings.reverb_host">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="reverb_port">{{ tr('reverb_port', 'Port') }}</label>
                                    <input id="reverb_port" type="text" class="form-control" v-model="settings.reverb_port">
                                </div>
                                <div class="col-12 col-md-6 form-group">
                                    <label for="reverb_scheme">{{ tr('reverb_scheme', 'Scheme') }}</label>
                                    <AppSelect id="reverb_scheme" v-model="settings.reverb_scheme" :allow-empty="false"
                                        :options="['http', 'https']" />
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-info mb-0">
                            {{ tr('realtime_package_note', 'Saving here does not send anything over websocket by itself. This package must also be installed on the server for the driver to work:') }}
                            <code>{{ settings.broadcast_driver === 'pusher' ? 'pusher/pusher-php-server' : 'laravel/reverb' }}</code>
                        </div>

                        <div class="settings-actions">
                            <b-button v-if="$can('realtime_settings')" type="submit" variant="primary" :disabled="isSaving">
                                {{ __('update') }}
                                <b-spinner v-if="isSaving" small :label="__('spinning', 'Spinning')"></b-spinner>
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
    data: function () {
        return {
            isSaving: false,
            settings: {
                broadcast_driver: 'pusher',
                pusher_app_id: '',
                pusher_app_key: '',
                pusher_app_secret: '',
                pusher_app_cluster: '',
                reverb_app_id: '',
                reverb_app_key: '',
                reverb_app_secret: '',
                reverb_host: '',
                reverb_port: '',
                reverb_scheme: 'http',
            },
        }
    },
    created: function () {
        this.getSettings();
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        getSettings() {
            axios.get(this.$apiUrl + '/realtime_settings').then((response) => {
                if (response.data.data) {
                    Object.assign(this.settings, response.data.data);
                }
            });
        },
        saveRecord() {
            this.isSaving = true;
            let formData = new FormData();
            for (let key in this.settings) {
                formData.append(key, this.settings[key] ?? '');
            }

            axios.post(this.$apiUrl + '/realtime_settings/save', formData).then((res) => {
                if (res.data.status === 1) {
                    this.showMessage("success", res.data.message);
                } else {
                    this.showError(res.data.message);
                }
                this.isSaving = false;
            }).catch((error) => {
                if (error.request && error.request.statusText) {
                    this.showError(error.request.statusText);
                } else if (error.message) {
                    this.showError(error.message);
                } else {
                    this.showError(this.__('something_went_wrong'));
                }
                this.isSaving = false;
            });
        },
    },
}
</script>
