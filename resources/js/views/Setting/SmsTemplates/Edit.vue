<template>
   <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" no-fade static>
      <template #footer><div class="d-flex justify-content-end">
         <b-button variant="outline-secondary" class="mr-2" @click="hideModal">{{ __('cancel') }}</b-button>
         <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">
            {{ __('save') }}
            <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
         </b-button>
      </div></template>
      <form ref="my-form" @submit.prevent="saveRecord">
         <ai-writer-box :url="$apiUrl + '/sms_templates/ai_write'" :payload="aiPayload" @result="onAiResult" />
         <!-- Same as Notification Templates: click a variable to insert it where the cursor is (title or message) -->
         <div v-if="variables.length" class="py-2 mb-2 small text-muted">
            <strong>{{ __('placeholders') }}:</strong>
            {{ __('click_to_insert_at_cursor_location') }}
            <div class="mt-1">
               <button v-for="v in variables" :key="v" type="button" class="btn btn-sm btn-outline-primary me-1 mb-1"
                  @mousedown.prevent @click="insertVariable(v)" v-text="v"></button>
            </div>
         </div>
         <div class="row">
            <div class="form-group col-12">
               <label>{{ __('title') }}</label>
               <input ref="title" type="text" class="form-control" required v-model="title" @focus="activeField = 'title'">
            </div>
            <div class="form-group col-12">
               <label>{{ __('message') }}</label>
               <textarea ref="message" class="form-control" rows="4" required v-model="message" @focus="activeField = 'message'"></textarea>
               <small class="d-block mt-1" :class="message.length > 160 ? 'sms-count--over' : 'text-muted'">{{ message.length }} / 160</small>
            </div>
            <div class="form-group col-12">
               <label class="mb-1">{{ tr('gateway_template_ids', 'Gateway template ids (DLT)') }}</label>
               <p class="text-muted small mb-2">{{ tr('gateway_template_ids_hint', 'Needed only for MSG91 and 2Factor (and Fast2SMS on its DLT route). The variables are sent in the order the [placeholders] appear in the message.') }}</p>
               <div class="row g-2">
                  <div class="col-12 col-md-4" v-for="g in gatewayKeys" :key="g.key">
                     <label class="small text-muted mb-1" :for="'gtid_' + g.key">{{ g.label }}</label>
                     <input type="text" class="form-control" :id="'gtid_' + g.key" v-model="templateIds[g.key]" :placeholder="g.label">
                  </div>
               </div>
            </div>
         </div>
         <button ref="dummy_submit" class="d-none"></button>
      </form>
   </b-modal>
</template>

<script>
   import axios from 'axios';
   import AiWriterBox from '../../../components/AiWriterBox.vue';

   export default {
       components: { AiWriterBox },
       props: ['record'],
       data: function(){
           return {
               isLoading: false,
               id: this.record ? this.record.id : null,
               title: this.record ? this.record.title : '',
               message: this.record ? this.record.message : '',
               templateIds: Object.assign({ msg91: '', fast2sms: '', twofactor: '' }, (this.record && this.record.gateway_template_ids) || {}),
               variables: (this.record && Array.isArray(this.record.placeholders)) ? this.record.placeholders : [],
               activeField: 'message', // the message is where SMS variables usually go
               gatewayKeys: [{ key: 'msg91', label: 'MSG91' }, { key: 'fast2sms', label: 'Fast2SMS' }, { key: 'twofactor', label: '2Factor' }],
           };
       },
       computed: {
           modal_title: function(){
               let title = __('edit');
               title += " ";
               title += __('sms_template');
               return title;
           },
       },
       methods: {
           tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
           aiPayload() {
               return { type: (this.record && (this.record.type || this.record.title)) || '', placeholders: this.variables, title: this.title, message: this.message };
           },
           // AI draft: fills title and message; says so when tokens were dropped or the text is still over one SMS.
           onAiResult(d, note) {
               if (d.title) this.title = d.title;
               if (d.message) this.message = d.message;
               const notes = [];
               if (d.over_limit) notes.push(this.tr('ai_sms_over_limit', 'Still over 160 characters: shorten it before saving.'));
               if (Array.isArray(d.removed) && d.removed.length) notes.push(this.tr('ai_removed_placeholders', 'Removed unknown placeholders:') + ' ' + d.removed.join(', '));
               note(notes.join(' '));
           },
           // Inserts at the cursor of the last focused field (message when none was focused) and keeps the cursor after it.
           insertVariable(token) {
               const field = this.activeField;
               const el = this.$refs[field];
               const current = this[field] || '';
               const start = el && typeof el.selectionStart === 'number' ? el.selectionStart : current.length;
               const end = el && typeof el.selectionEnd === 'number' ? el.selectionEnd : current.length;
               this[field] = current.substring(0, start) + token + current.substring(end);
               this.$nextTick(() => {
                   if (!el) return;
                   el.focus();
                   el.selectionStart = el.selectionEnd = start + token.length;
               });
           },
           showModal() {
               this.$refs['my-modal'].show();
           },
           hideModal() {
               this.$refs['my-modal'].hide();
           },
           saveRecord: function(){
            let vm = this;
               this.isLoading = true;

               let formData = new FormData();
               if(this.id) {
                   formData.append('id', this.id);
               }
               formData.append('title', this.title);
               formData.append('message', this.message);
               Object.keys(this.templateIds).forEach(k => formData.append('gateway_template_ids[' + k + ']', this.templateIds[k] || ''));

               let url = this.$apiUrl + '/sms_templates/update';

               axios.post(url, formData, {
                   headers: {
                       'Content-Type': 'multipart/form-data'
                   }
               }).then(res => {
                   let data = res.data;
                   
                   if (data.status === 1) {
                       this.$eventBus.$emit('SmsTemplatesSaved', data.message);
                       this.hideModal();
                   } else {
                       this.showError(data.message);
                       this.isLoading = false;
                   }
               }).catch(error => {
                   this.isLoading = false;
                   if (error.request.statusText) {
                       this.showError(error.request.statusText);
                   } else if (error.message) {
                       this.showError(error.message);
                   } else {
                       this.showError(__('something_went_wrong'));
                   }
               });
           }
       },
       mounted(){
           this.showModal();
       }
   }
</script>

<style scoped>
.sms-count--over { color: var(--theme-error-600); font-weight: 600; }
:global(body.theme-dark) .sms-count--over { color: var(--theme-error-400); }
</style>
