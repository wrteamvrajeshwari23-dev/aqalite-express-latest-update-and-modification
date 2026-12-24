<template>
    <!-- Seller panel sign-in: shared form (components/PanelLoginForm.vue), POST /login with type 3. -->
    <panel-login-form :type="3" demo-email="seller@gmail.com" home-path="/seller" register-to="/seller/register"
        resubmit-path="/seller/details" :subtitle="__('please_login_to_your_seller_account')" />
</template>
<script>
import PanelLoginForm from '../../components/PanelLoginForm.vue';

export default {
    components: { PanelLoginForm },
};
</script>
