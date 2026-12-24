<template>
    <div class="deeplink-settings-page">
        <page-header :title="__('deeplink_settings')"
            :crumbs="[{ label: __('settings'), to: '/system_settings' }]" />
        <section class="section">
            <form @submit.prevent="saveRecord">
                <div class="card settings-section-card">
                    <div class="card-header">
                        <h4 class="card-title float-none">{{ __('deeplink_settings') }}</h4>
                        <p class="settings-card-desc">{{ tr('deeplink_settings_desc', 'Deeplink configuration used by the website and the mobile apps to open in-app screens.') }}</p>
                    </div>
                    <div class="card-body">
                        <div class="settings-group">
                            <h6 class="settings-group-title">{{ tr('deeplink_scheme_group', 'App link scheme') }}</h6>
                            <div class="alert alert-info">
                                <b>{{ tr('deeplink_how_it_works', 'How deeplinks work') }}</b>
                                <p class="mb-0 mt-1">
                                    {{ tr('deeplink_scheme_explain', 'The scheme is the custom URL prefix the apps respond to: lowercase, without "://". For example:') }}
                                    <code>emarket</code>
                                </p>
                            </div>
                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label for="deeplink_scheme">{{ tr('deeplink_schema', 'Deeplink Schema') }} <span class="text-danger">*</span></label>
                                    <input id="deeplink_scheme" type="text" class="form-control" placeholder="emarket" v-model.trim="settings.deeplink_scheme" required>
                                    <small class="settings-help">{{ tr('deeplink_schema_help', 'Lowercase letters, numbers, "+", "." or "-", starting with a letter.') }}</small>
                                </div>
                            </div>
                        </div>
                        <div class="settings-actions">
                            <b-button v-if="$can('deeplink_settings')" type="submit" variant="primary" :disabled="isSaving">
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
                deeplink_scheme: '',
            },
        }
    },
    created: function () {
        this.getSettings();
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        getSettings() {
            axios.get(this.$apiUrl + '/deeplink_settings').then((response) => {
                if (response.data.data) {
                    this.settings.deeplink_scheme = response.data.data.deeplink_scheme ?? '';
                }
            });
        },
        saveRecord() {
            const scheme = (this.settings.deeplink_scheme || '').trim();
            if (!/^[a-z][a-z0-9+.-]*$/.test(scheme)) {
                this.showError(this.tr('deeplink_schema_invalid', 'Deeplink schema must be lowercase, start with a letter and contain no "://" or spaces.'));
                return;
            }
            this.isSaving = true;
            let formData = new FormData();
            for (let key in this.settings) {
                formData.append(key, this.settings[key] ?? '');
            }

            axios.post(this.$apiUrl + '/deeplink_settings/save', formData).then((res) => {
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
