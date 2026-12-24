<template>
    <!-- Delivery boy panel sign-in: shared form (components/PanelLoginForm.vue), POST /login with type 4. -->
    <panel-login-form :type="4" demo-email="delivery@gmail.com" home-path="/delivery_boy"
        register-to="/delivery_boy/register" resubmit-path="/delivery_boy/details"
        :subtitle="__('please_login_to_your_delivery_boy_account')" />
</template>
<script>
import PanelLoginForm from '../../components/PanelLoginForm.vue';

export default {
    components: { PanelLoginForm },
};
</script>
