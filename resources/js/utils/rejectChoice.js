import axios from 'axios';
import { escapeHtml } from './escapeHtml';

/**
 * Seller / delivery boy registration requests (admin only).
 *
 *  - rejectChoiceHtml / readRejectChoice: the Reject dialog's choice "Ask to correct and resubmit" (default, status 2)
 *    or "Block (reject permanently)" (status 4). Used as SweetAlert `html` next to the required reason textarea; read the
 *    choice in `preConfirm`. Styles: RegistrationReviewBadges.vue.
 *  - blockRequest / unblockRequest: the Block (reason required) and Unblock (back to Rejected) actions.
 *
 * type: 'seller' | 'delivery_boy'.
 */
const base = (vm, type) => vm.$apiUrl + (type === 'seller' ? '/sellers' : '/delivery_boys');
const reasonValidator = (vm) => (value) => {
    const v = (value || '').trim();
    if (v === '') return vm.__('reason_for_rejection_is_required', 'The reason for rejection is required.');
    if (v.length > 500) return vm.__('reason_may_not_be_longer_than_500', 'The reason may not be longer than 500 characters.');
};

export function rejectChoiceHtml(vm, text) {
    const t = (k, f) => vm.__(k, f);
    const option = (value, checked, title, note) =>
        `<label class="rr-reject-option"><input type="radio" name="rr_reject_mode" value="${value}"${checked ? ' checked' : ''}>`
        + `<span>${escapeHtml(title)}<small>${escapeHtml(note)}</small></span></label>`;
    return `<p class="rr-reject-text">${escapeHtml(text)}</p>`
        + `<div class="rr-reject-choice" role="radiogroup" aria-label="${escapeHtml(t('rejection_type', 'Rejection type'))}">`
        + option(1, true, t('ask_to_correct_and_resubmit', 'Ask to correct and resubmit'),
            t('can_correct_and_resubmit_note', 'They can sign in, fix their details and send the request again.'))
        + option(0, false, t('block_reject_permanently', 'Block (reject permanently)'),
            t('block_request_note', 'They cannot sign in or register again with this email until you unblock them.'))
        + `</div>`;
}

/** true = may correct and resubmit (default), false = block. */
export function readRejectChoice(vm) {
    const popup = vm.$swal.getPopup && vm.$swal.getPopup();
    const checked = popup ? popup.querySelector('input[name="rr_reject_mode"]:checked') : null;
    return !checked || checked.value === '1';
}

function post(vm, url, payload) {
    return axios.post(url, payload).then(res => {
        const data = res.data || {};
        if (data.status === 1) {
            vm.showMessage('success', data.message);
            return true;
        }
        vm.showError(data.message);
        return false;
    }).catch(error => {
        if (!error.fvShown) vm.showError(error.message || vm.__('something_went_wrong', 'Something went wrong!'));
        return false;
    });
}

/** Block (reject permanently): asks for the reason (pre-filled with the last one). Resolves true when done. */
export function blockRequest(vm, { type, id, name, remark }) {
    return vm.$swal.fire({
        title: vm.__('block', 'Block') + ' ' + (name || '#' + id) + '?',
        text: vm.__('block_request_note', 'They cannot sign in or register again with this email until you unblock them.'),
        input: 'textarea',
        inputValue: remark || '',
        inputPlaceholder: vm.__('reason_for_rejection', 'Reason for rejection'),
        inputAttributes: { 'aria-label': vm.__('reason_for_rejection', 'Reason for rejection'), maxlength: 500 },
        inputValidator: reasonValidator(vm),
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: vm.__('block', 'Block'),
        cancelButtonText: vm.__('cancel', 'Cancel'),
        confirmButtonColor: 'var(--theme-error-500)',
    }).then(result => result.isConfirmed
        ? post(vm, base(vm, type) + '/block', { id, remark: String(result.value || '').trim() })
        : false);
}

/** Unblock: back to Rejected, so the person can correct and resubmit. Resolves true when done. */
export function unblockRequest(vm, { type, id, name }) {
    return vm.$swal.fire({
        title: vm.__('unblock', 'Unblock') + ' ' + (name || '#' + id) + '?',
        text: vm.__('unblock_request_note', 'The request goes back to Rejected: they can sign in, correct their details and resubmit.'),
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: vm.__('unblock', 'Unblock'),
        cancelButtonText: vm.__('cancel', 'Cancel'),
        confirmButtonColor: 'var(--theme-primary-500)',
    }).then(result => result.isConfirmed ? post(vm, base(vm, type) + '/unblock', { id }) : false);
}
