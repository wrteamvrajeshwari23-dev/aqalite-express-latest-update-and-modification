<template>
    <div>
        <div class="error-state-wrap error-state-wrap--page">
            <div class="card error-state-card">
                <div class="card-body text-center">
                    <div class="error-state-code">500</div>
                    <h1 class="error-state-title">{{ __('system_error', 'System Error') }}</h1>
                    <p class="error-state-text">{{ __('website_currently_unavailable', 'The website is currently unavailable. Try again later or contact the developer.') }}</p>
                    <div class="error-state-actions">
                        <router-link :to="homePath" class="btn btn-primary"><i class="bi bi-house-door me-2"></i>{{ __('dashboard') }}</router-link>
                        <button type="button" class="btn btn-outline-secondary" @click="$router.go(-1)"><i class="bi bi-arrow-left me-2"></i>{{ __('go_back', 'Go Back') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
import Auth from "../../Auth";

export default {
    data : function(){
        return {
            img_url: this.$baseUrl + '/images/error-500.png'
        };
    },
    computed: {
        // Dashboard of the panel the user came from (admin / seller / delivery boy)
        homePath: function () {
            const path = (this.$route && this.$route.path) || '';
            if (path.indexOf('/seller') === 0) return '/seller';
            if (path.indexOf('/delivery_boy') === 0) return '/delivery_boy';
            return '/dashboard';
        }
    },
};
</script>

<style scoped>

@media (max-width: 575.98px) {
    .error-state-card .card-body {
        padding: 32px 20px;
    }

    .error-state-code {
        font-size: 56px;
    }

    .error-state-actions .btn {
        flex: 1 1 100%;
        justify-content: center;
    }
}
</style>
