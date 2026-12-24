<template>
    <!-- Same form as the seller registration page (no separate copy to drift apart): see SellerRegister.vue, mode "details". -->
    <seller-register mode="details" />
</template>
<script>
import SellerRegister from './SellerRegister.vue';

/**
 * /seller/details: the signed-in seller's registration form (complete the profile, or correct and resubmit a rejected
 * request). Saves through POST api/seller/details (AdminAuthController::saveSellerDetails).
 */
export default {
    name: 'SellerDetails',
    components: { SellerRegister },
};
</script>
