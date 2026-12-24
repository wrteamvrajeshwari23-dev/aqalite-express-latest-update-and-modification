<template>
  <b-modal ref="my-modal" :title="modal_title" @hidden="$emit('modalClose')" size="lg" scrollable no-close-on-backdrop no-fade static id="mymodal" no-trap>
      <template #footer><div class="d-flex justify-content-end gap-2 w-100">
          <b-button variant="outline-secondary" @click="hideModal">{{ __('cancel') }}</b-button>
          <b-button variant="primary" @click="$refs['dummy_submit'].click()" :disabled="isLoading">{{ __('save') }}
              <b-spinner v-if="isLoading" small :label="__('spinning', 'Spinning')"></b-spinner>
          </b-button>
      </div></template>
      <form ref="my-form" @submit.prevent="saveRecord">

          <div v-if="emailError" class="alert alert-warning alert-dismissible fade show" role="alert">
              <strong><i class="bi bi-exclamation-triangle"></i> {{ __('warning') }}</strong>
              {{ emailErrorMessage }}
              <button
                  type="button"
                  class="btn-close"
                  data-bs-dismiss="alert"
                  :aria-label="__('close', 'Close')"
              ></button>
          </div>

          <ai-writer-box :url="$apiUrl + '/email_templates/ai_write'" :payload="aiPayload" @result="onAiResult"
              :placeholder="__('ai_email_placeholder', 'e.g. Thank the customer for the order and explain when it will arrive')" />
          <div class="row">

              <div class="form-group col-12 col-md-6 mb-3">
                  <label for="type">{{ __('type') }}</label>
                  <input type="text" name="type" id="type" required v-model="type" class="form-control" :placeholder="__('type')" >
              </div>
            
              <div class="form-group col-12 col-md-6 mb-3">
                  <label for="title"> {{ __('title') }}</label>
                  <input type="text" name="title" id="title" required v-model="title" class="form-control" :placeholder="__('title')" >
              </div>

              <div class="form-group col-12 mb-3">
                  <label for="message"> {{ __('message') }}</label>
                  <div class="mb-3">
                      
                       <rich-editor
                          :placeholder="__('enter_message')"
                          v-model="message"
                      />
                  </div>
              </div>
          </div>
          <button ref="dummy_submit" class="d-none"></button>
      </form>
  </b-modal>
</template>

<script>
import axios from 'axios';
import Select2 from 'vue3-select2-component';
import AiWriterBox from '../../components/AiWriterBox.vue';
export default {
  props: ['record'],
  components: {
      Select2, AiWriterBox },
  data : function(){
      return {
          isLoading: false,
          id: this.record ? this.record.id : null ,
          type: this.record ? this.record.type : "" ,
          title: this.record ? this.record.title : "" ,
          message: this.record ? this.record.message : "" ,
        

          emailError:false,
          emailErrorMessage:"",
      };
  },
  computed: {
      modal_title: function(){
          let title = this.id ? __('edit') : __('add') ;
          title += " ";
          title += __('email_template');
          return title;
      },
     
  },
  methods: {
      aiPayload() {
          return { type: this.type || '', placeholders: [], title: this.title, message: this.message };
      },
      onAiResult(d, note) {
          if (d.title) this.title = d.title;
          if (d.message) this.message = d.message;
          note(Array.isArray(d.removed) && d.removed.length ? this.__('ai_removed_placeholders', 'Removed unknown placeholders:') + ' ' + d.removed.join(', ') : '');
      },
      showModal() {
          this.$refs['my-modal'].show()
      },
      hideModal() {
          this.$refs['my-modal'].hide()
      },

     
      saveRecord: function(){
          let vm = this;
          this.isLoading = true;
          let formData = new FormData();
          if(this.id) {
              formData.append('id', this.id);
          }
          formData.append('type', this.type);
          formData.append('title', this.title);
          formData.append('message', this.message);
          let url = this.$apiUrl + '/email_templates/save';
          if(this.id){
              url = this.$apiUrl + '/email_templates/update';
          }
          axios.post(url, formData, {
              headers: {
                  'Content-Type': 'multipart/form-data'
              }
          }).then(res => {
              let data = res.data;
              if (data.status === 1) {
                  let email_templates = data.data;

                  if(email_templates && email_templates?.status === 0){
                      this.emailError = true;
                      this.emailErrorMessage = email.message;
                  }

                  setTimeout(function () {
                      vm.$eventBus.$emit('emailSaved', data.message);
                      vm.hideModal();
                      vm.$swal.close();
                      vm.$router.push({path: '/email_templates'});
                  }, 2000);
              }else{
                  vm.showError(data.message);
                  vm.isLoading = false;
              }
          }).catch(error => {
              vm.isLoading = false;

              if (error.message) {
                  this.showError(error.message);
              } else if (error.request.statusText && error.request.statusText !== "" && typeof error.request.statusText !== 'undefined') {
                  this.showError(error.request.statusText);
              }else {
                  this.showError(__('something_went_wrong', 'Something went wrong!'));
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

</style>