<template>
    <!-- Admin panel sign-in: shared form (components/PanelLoginForm.vue), POST /login with type 1. -->
    <panel-login-form :type="1" demo-email="admin@gmail.com" home-path="/dashboard"
        :subtitle="__('please_login_to_your_account')" />
</template>
<script>
import PanelLoginForm from '../components/PanelLoginForm.vue';

export default {
    components: { PanelLoginForm },
};
</script>
