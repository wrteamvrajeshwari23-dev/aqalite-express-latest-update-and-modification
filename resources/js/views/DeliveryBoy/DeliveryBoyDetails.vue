<template>
    <!-- Same form as the delivery boy registration page (no separate copy to drift apart): see DeliveryBoyRegister.vue, mode "details". -->
    <delivery-boy-register mode="details" />
</template>
<script>
import DeliveryBoyRegister from './DeliveryBoyRegister.vue';

/**
 * /delivery_boy/details: the signed-in rider's registration form (complete the profile, or correct and resubmit a
 * rejected request). Saves through POST api/delivery_boy/details (AdminAuthController::saveDeliveryBoyDetails).
 */
export default {
    name: 'DeliveryBoyDetails',
    components: { DeliveryBoyRegister },
};
</script>
