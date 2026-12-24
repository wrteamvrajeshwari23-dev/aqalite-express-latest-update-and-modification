/**
 * Delete with Undo: the row disappears at once, a toast offers "Undo" for a few seconds, and only then is the delete
 * sent to the server. Undo puts the row back and sends nothing.
 *
 *   undoableDelete({
 *       message: __('product_deleted', 'Product deleted'),
 *       hide: () => { this.rows = this.rows.filter(r => r.id !== row.id); },
 *       restore: () => { this.getRecords(); },
 *       commit: () => axios.post(this.$apiUrl + '/products/delete', { id: row.id }),
 *   }).then(done => { if (done) this.getRecords(); });
 *
 * Resolves true after the delete was sent and succeeded, false when undone or when the server refused (then restore()
 * runs and the server message is shown). A delete still waiting is sent at once when the tab is closed or reloaded.
 * Bulk deletes keep their confirmation dialog; this is for one row at a time.
 */
const DEFAULT_DELAY = 5000;
const pending = new Set();
let styled = false;

function injectStyle() {
    if (styled) return;
    styled = true;
    const css = `
.undo-toast-stack{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:2000;display:flex;flex-direction:column;gap:8px;align-items:center;pointer-events:none}
.undo-toast{pointer-events:auto;position:relative;overflow:hidden;display:flex;align-items:center;gap:12px;min-width:280px;max-width:min(92vw,460px);padding:10px 12px 12px 16px;border-radius:var(--ui-radius);border:1px solid var(--ui-border-strong);background:var(--ui-surface);color:var(--ui-text);box-shadow:var(--ui-shadow);font-size:13px}
.undo-toast__msg{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.undo-toast__btn{border:1px solid color-mix(in srgb,var(--theme-primary-500) 45%,transparent);background:color-mix(in srgb,var(--theme-primary-500) 12%,transparent);color:var(--theme-primary-500);border-radius:var(--ui-radius-sm);padding:4px 12px;font-weight:600;font-size:13px;cursor:pointer}
.undo-toast__btn:hover,.undo-toast__btn:focus-visible{background:color-mix(in srgb,var(--theme-primary-500) 22%,transparent);outline:none}
.undo-toast__bar{position:absolute;left:0;bottom:0;height:3px;width:100%;background:var(--theme-primary-500);transform-origin:left;animation:undo-toast-shrink linear forwards}
@keyframes undo-toast-shrink{from{transform:scaleX(1)}to{transform:scaleX(0)}}
@media (prefers-reduced-motion:reduce){.undo-toast__bar{animation:none;opacity:.5}}`;
    const el = document.createElement('style');
    el.setAttribute('data-undo-toast', '');
    el.textContent = css;
    document.head.appendChild(el);
}

function stack() {
    let el = document.querySelector('.undo-toast-stack');
    if (!el) {
        el = document.createElement('div');
        el.className = 'undo-toast-stack';
        el.setAttribute('aria-live', 'polite');
        document.body.appendChild(el);
    }
    return el;
}

function t(key, fallback) {
    return typeof window.__ === 'function' ? window.__(key, fallback) : fallback;
}

export function undoableDelete({ message, hide, restore, commit, delay = DEFAULT_DELAY, onError }) {
    injectStyle();
    try { hide && hide(); } catch (e) { /* the list re-renders on restore */ }

    return new Promise(resolve => {
        const toast = document.createElement('div');
        toast.className = 'undo-toast';
        toast.setAttribute('role', 'status');
        const msg = document.createElement('span');
        msg.className = 'undo-toast__msg';
        msg.textContent = message || t('deleted', 'Deleted');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'undo-toast__btn';
        btn.textContent = t('undo', 'Undo');
        const bar = document.createElement('span');
        bar.className = 'undo-toast__bar';
        bar.style.animationDuration = delay + 'ms';
        toast.append(msg, btn, bar);
        stack().appendChild(toast);

        let settled = false;
        const entry = { send: () => send() };
        const close = () => { toast.remove(); pending.delete(entry); clearTimeout(timer); };

        const send = () => {
            if (settled) return;
            settled = true;
            close();
            Promise.resolve().then(commit).then(res => {
                const data = res && res.data;
                if (data && data.status === 0) {
                    try { restore && restore(); } catch (e) { /* ignore */ }
                    (onError || showError)(data.message);
                    resolve(false);
                } else {
                    resolve(true);
                }
            }).catch(err => {
                try { restore && restore(); } catch (e) { /* ignore */ }
                (onError || showError)(err && err.message);
                resolve(false);
            });
        };

        btn.addEventListener('click', () => {
            if (settled) return;
            settled = true;
            close();
            try { restore && restore(); } catch (e) { /* ignore */ }
            resolve(false);
        });

        const timer = setTimeout(send, delay);
        pending.add(entry);
        btn.focus({ preventScroll: true });
    });
}

function showError(message) {
    const text = message || t('something_went_wrong', 'Something went wrong');
    if (window.Swal && typeof window.Swal.fire === 'function') {
        window.Swal.fire({ icon: 'error', text, toast: true, position: 'top-end', timer: 4000, showConfirmButton: false });
    } else if (window.toastr) {
        window.toastr.error(text);
    }
}

/** Sends every delete still waiting (tab closed or reloaded). */
if (typeof window !== 'undefined') {
    window.addEventListener('pagehide', () => { Array.from(pending).forEach(p => p.send()); });
}
