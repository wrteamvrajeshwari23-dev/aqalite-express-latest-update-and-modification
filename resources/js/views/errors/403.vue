<template>
    <div>
        <div class="error-state-wrap">
            <div class="card error-state-card">
                <div class="card-body text-center">
                    <div class="error-state-code">403</div>
                    <h1 class="error-state-title">{{ __('forbidden', 'Forbidden') }}</h1>
                    <p class="error-state-text">{{ __('unauthorized_to_see_this_page', 'You are unauthorized to see this page.') }}</p>
                    <div class="error-state-actions">
                        <router-link :to="homePath" class="btn btn-primary error-state-home">
                            <i class="bi me-2" :class="signedIn ? 'bi-house-door' : 'bi-box-arrow-in-right'" aria-hidden="true"></i>{{ signedIn ? __('dashboard') : __('login') }}
                        </router-link>
                        <button v-if="canGoBack" type="button" class="btn btn-outline-secondary" @click="$router.go(-1)"><i class="bi bi-arrow-left me-2" aria-hidden="true"></i>{{ __('go_back', 'Go Back') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
<script>
import Auth from "../../Auth";
import { loginPathFor } from "../../IntendedUrl.js";

// No automatic redirect: it moved people away before they could read why. The buttons below take them on.
export default {
    computed: {
        signedIn() {
            return Auth.check();
        },
        // Dashboard of the panel the user came from (admin / seller / delivery boy), or its login when signed out.
        homePath() {
            const path = (this.$route && this.$route.path) || '';
            if (!this.signedIn) return loginPathFor(path);
            if (path.indexOf('/seller') === 0) return '/seller';
            if (path.indexOf('/delivery_boy') === 0) return '/delivery_boy';
            return '/dashboard';
        },
        canGoBack() {
            return window.history.length > 1;
        },
    },
};
</script>

<style scoped>
/* filled brand button made from a link: keep its text white (global link colour is the brand colour) */
.error-state-actions .error-state-home,
.error-state-actions .error-state-home i {
    color: #fff !important;
}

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
