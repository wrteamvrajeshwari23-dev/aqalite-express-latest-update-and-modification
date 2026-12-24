/**
 * Media library upload queue.
 *
 * Images chosen on the Media page are stored in the browser's IndexedDB (files stay on disk there, not in memory) and
 * uploaded to POST /media/save in batches of BATCH_SIZE, one batch after another. Because the queue is stored, a page
 * refresh, a browser restart or moving to another page does not lose it: it resumes when the panel is open again,
 * for the same signed-in account. Only one tab uploads at a time (Web Locks), so two tabs never send the same files.
 *
 * Progress (uploaded / waiting / failed, current batch, bytes, estimated time left) is kept in `queueState`, a
 * reactive object the Media page shows. The estimate is remaining bytes divided by the measured upload speed.
 *
 * A batch the server refuses as too large (HTTP 413, low post_max_size on the server) is split in two and retried.
 * A batch the server answers with an error (status 0) is marked failed with that message, and the queue goes on.
 * A network error pauses the queue and retries with a growing delay.
 *
 * A batch is marked "sending" (with the time) before it goes out. If the page closes while it is on the way, the
 * next start looks each of those files up in the media list (GET /media, search by name): a file the server already
 * saved after that time counts as uploaded, so a refresh mid-batch does not upload the same images twice.
 */
import axios from 'axios';
import { reactive } from 'vue';
import Auth from '../Auth.js';

export const BATCH_SIZE = 10;
const DB_NAME = 'emarket-media-upload';
const STORE = 'items';
const META = 'meta';
const RETRY_DELAYS = [3000, 8000, 20000, 45000];

export const queueState = reactive({
    supported: typeof indexedDB !== 'undefined',
    running: false,
    paused: false,
    waiting: 0,          // queued, not yet uploaded
    failed: 0,
    uploaded: 0,         // in the current run
    total: 0,            // uploaded + waiting + failed in the current run
    batch: 0,            // current batch number in this run
    batches: 0,          // estimated batches for this run
    bytesDone: 0,        // uploaded bytes in this run (live during a batch)
    bytesLeft: 0,        // bytes still waiting
    speed: 0,            // bytes per second, measured
    etaSeconds: null,
    status: '',          // '', 'uploading', 'retrying', 'done', 'stopped'
    message: '',
    failedItems: [],     // [{ id, name, error }]
});

const listeners = new Set();
/** Called after every batch that saved files (the Media page reloads its list). */
export function onBatchUploaded(fn) { listeners.add(fn); return () => listeners.delete(fn); }

const ownerKey = () => {
    const u = Auth.user;
    return u && u.id ? `${u.id}` : '';
};

/* ---------------- IndexedDB ---------------- */

let dbPromise = null;
function db() {
    if (!dbPromise) {
        dbPromise = new Promise((resolve, reject) => {
            const req = indexedDB.open(DB_NAME, 1);
            req.onupgradeneeded = () => {
                const d = req.result;
                if (!d.objectStoreNames.contains(STORE)) {
                    const s = d.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true });
                    s.createIndex('owner', 'owner');
                }
                if (!d.objectStoreNames.contains(META)) d.createObjectStore(META, { keyPath: 'owner' });
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }
    return dbPromise;
}

function tx(storeName, mode, fn) {
    return db().then(d => new Promise((resolve, reject) => {
        const t = d.transaction(storeName, mode);
        const store = t.objectStore(storeName);
        let result;
        Promise.resolve(fn(store)).then(r => { result = r; });
        t.oncomplete = () => resolve(result);
        t.onerror = () => reject(t.error);
        t.onabort = () => reject(t.error);
    }));
}

const reqP = req => new Promise((resolve, reject) => { req.onsuccess = () => resolve(req.result); req.onerror = () => reject(req.error); });

function allItems(owner) {
    return tx(STORE, 'readonly', store => reqP(store.index('owner').getAll(owner)));
}

function getMeta(owner) {
    return tx(META, 'readonly', store => reqP(store.get(owner))).then(m => m || { owner, uploaded: 0, bytesDone: 0, activeMs: 0 });
}

function putMeta(meta) {
    return tx(META, 'readwrite', store => { store.put(meta); });
}

/* ---------------- state ---------------- */

let meta = null;

async function refreshState() {
    const owner = ownerKey();
    if (!owner || !queueState.supported) return;
    const items = await allItems(owner);
    meta = meta && meta.owner === owner ? meta : await getMeta(owner);
    const waiting = items.filter(i => i.status === 'queued' || i.status === 'sending');
    const failed = items.filter(i => i.status === 'failed');
    queueState.waiting = waiting.length;
    queueState.failed = failed.length;
    queueState.failedItems = failed.map(i => ({ id: i.id, name: i.name, error: i.error || '' }));
    queueState.uploaded = meta.uploaded || 0;
    queueState.total = queueState.uploaded + waiting.length + failed.length;
    queueState.bytesLeft = waiting.reduce((n, i) => n + (i.size || 0), 0);
    queueState.bytesDone = meta.bytesDone || 0;
    queueState.speed = meta.activeMs > 2000 ? (meta.bytesDone / (meta.activeMs / 1000)) : queueState.speed;
    const doneBatches = Math.ceil(queueState.uploaded / BATCH_SIZE);
    queueState.batches = doneBatches + Math.ceil(waiting.length / BATCH_SIZE);
    updateEta();
}

function updateEta(liveBytes = 0) {
    const left = Math.max(0, queueState.bytesLeft - liveBytes);
    queueState.etaSeconds = queueState.speed > 0 && left > 0 ? Math.round(left / queueState.speed) : (left > 0 ? null : 0);
}

/* ---------------- public API ---------------- */

/** Add files to the queue (stored in IndexedDB) and start uploading. */
export async function enqueue(files) {
    const owner = ownerKey();
    if (!owner || !queueState.supported || !files.length) return;
    // A new run starts when nothing is waiting: reset the run's counters.
    const items = await allItems(owner);
    if (!items.some(i => i.status === 'queued')) {
        meta = { owner, uploaded: 0, bytesDone: 0, activeMs: 0 };
        await putMeta(meta);
        queueState.speed = 0;
    }
    const now = Date.now();
    await tx(STORE, 'readwrite', store => {
        files.forEach((f, n) => store.add({ owner, name: f.name, type: f.type, size: f.size, blob: f, status: 'queued', addedAt: now + n }));
    });
    queueState.paused = false;
    queueState.status = 'uploading';
    await refreshState();
    run();
}

export function pause() { queueState.paused = true; }
export function resume() { queueState.paused = false; run(); }

/** Put failed items back in the queue. */
export async function retryFailed() {
    const owner = ownerKey();
    const items = await allItems(owner);
    await tx(STORE, 'readwrite', store => {
        items.filter(i => i.status === 'failed').forEach(i => { i.status = 'queued'; i.error = ''; store.put(i); });
    });
    queueState.paused = false;
    await refreshState();
    run();
}

/** Remove everything still waiting (and the failed list); files already uploaded stay. */
export async function cancelQueue() {
    const owner = ownerKey();
    const items = await allItems(owner);
    await tx(STORE, 'readwrite', store => { items.forEach(i => store.delete(i.id)); });
    meta = { owner, uploaded: 0, bytesDone: 0, activeMs: 0 };
    await putMeta(meta);
    queueState.status = 'stopped';
    await refreshState();
}

/** Forget a finished run (hides the progress panel). */
export async function dismiss() {
    const owner = ownerKey();
    const items = await allItems(owner);
    if (items.some(i => i.status === 'queued')) return;
    await tx(STORE, 'readwrite', store => { items.forEach(i => store.delete(i.id)); });
    meta = { owner, uploaded: 0, bytesDone: 0, activeMs: 0 };
    await putMeta(meta);
    queueState.status = '';
    queueState.message = '';
    await refreshState();
}

/** Load the stored queue for the signed-in account and continue uploading (app start, Media page). */
export async function restore() {
    if (!ownerKey() || !queueState.supported) return;
    await refreshState();
    if (queueState.waiting) {
        if (!queueState.status) queueState.status = 'uploading';
        run();
    } else if (queueState.uploaded || queueState.failed) {
        queueState.status = 'done';
    }
}

/* ---------------- runner ---------------- */

let runnerActive = false;

function run() {
    if (runnerActive || queueState.paused || !ownerKey()) return;
    runnerActive = true;
    const work = () => loop().finally(() => { runnerActive = false; queueState.running = false; });
    // One tab uploads at a time; others wait and find the queue empty (or carry on if the first tab closed).
    if (navigator.locks && navigator.locks.request) {
        navigator.locks.request('emarket-media-upload', work).catch(() => { runnerActive = false; });
    } else {
        work();
    }
}

const sleep = ms => new Promise(r => setTimeout(r, ms));

async function loop() {
    queueState.running = true;
    let retry = 0;
    let splitTo = BATCH_SIZE;
    await settleSending();
    while (!queueState.paused) {
        const owner = ownerKey();
        if (!owner) break;
        const queued = (await allItems(owner)).filter(i => i.status === 'queued').sort((a, b) => a.addedAt - b.addedAt);
        if (!queued.length) break;
        const batch = queued.slice(0, splitTo);

        const data = new FormData();
        batch.forEach(i => data.append('files[]', new File([i.blob], i.name, { type: i.type })));
        const batchBytes = batch.reduce((n, i) => n + (i.size || 0), 0);
        queueState.status = 'uploading';
        queueState.message = '';
        queueState.batch = Math.ceil((meta.uploaded || 0) / BATCH_SIZE) + 1;
        const started = performance.now();
        const before = meta.bytesDone || 0;
        const sentAt = Date.now();
        await tx(STORE, 'readwrite', store => { batch.forEach(i => { i.status = 'sending'; i.sentAt = sentAt; store.put(i); }); });

        let res;
        try {
            res = await axios.post((window.baseUrl || '') + '/api/media/save', data, {
                progress: false,
                onUploadProgress: e => {
                    const sent = Math.min(e.loaded || 0, batchBytes);
                    queueState.bytesDone = before + sent;
                    const secs = (meta.activeMs + (performance.now() - started)) / 1000;
                    if (secs > 1) queueState.speed = (before + sent) / secs;
                    updateEta(sent);
                },
            });
        } catch (err) {
            const code = err && err.response && err.response.status;
            if (code === 413 && splitTo > 1) {          // request too large for this server: smaller batches
                await requeue(batch);
                splitTo = Math.max(1, Math.floor(batch.length / 2));
                continue;
            }
            if (code && code >= 400 && code < 500 && code !== 408 && code !== 429) {
                await markFailed(batch, (err.response.data && err.response.data.message) || err.message);
                await refreshState();
                continue;
            }
            // Network error / server busy: the server may still have saved them, so check, then wait and try again.
            await settleSending();
            const delay = RETRY_DELAYS[Math.min(retry, RETRY_DELAYS.length - 1)];
            retry++;
            queueState.status = 'retrying';
            queueState.message = 'connection';
            queueState.bytesDone = before;
            await sleep(delay);
            continue;
        }
        retry = 0;
        const body = (res && res.data) || {};
        const elapsed = performance.now() - started;
        if (res.headers && res.headers['x-demo-mode-blocked']) {
            // Demo mode: nothing can be saved; stop instead of retrying on every page load (the demo notice shows).
            await markFailed(queued, body.message || (window.__ ? window.__('demo_mode_toast_title', 'Demo mode') : 'Demo mode'));
            await refreshState();
            break;
        }
        if (body.status === 1) {
            await tx(STORE, 'readwrite', store => { batch.forEach(i => store.delete(i.id)); });
            meta.uploaded = (meta.uploaded || 0) + batch.length;
            meta.bytesDone = before + batchBytes;
            meta.activeMs = (meta.activeMs || 0) + elapsed;
            await putMeta(meta);
            listeners.forEach(fn => { try { fn(batch.length); } catch (e) { /* listener error */ } });
        } else {
            await markFailed(batch, body.message || (window.__ ? window.__('upload_failed', 'Upload failed') : 'Upload failed'));
        }
        await refreshState();
    }
    await refreshState();
    if (!queueState.paused && !queueState.waiting) {
        queueState.status = 'done';
        if (queueState.uploaded || queueState.failed) doneListeners.forEach(fn => { try { fn({ ...queueState }); } catch (e) { /* listener error */ } });
    }
}

const doneListeners = new Set();
/** Called when a run ends (nothing left waiting). */
export function onQueueDone(fn) { doneListeners.add(fn); return () => doneListeners.delete(fn); }

async function requeue(batch) {
    await tx(STORE, 'readwrite', store => { batch.forEach(i => { i.status = 'queued'; store.put(i); }); });
}

/** Stored name on the server: lower case, spaces as dashes, prefixed "<unix time>_" (MediaApiController::save). */
const serverName = name => String(name || '').toLowerCase().replace(/ /g, '-');

/**
 * Items left "sending" (page closed, or the connection dropped, while their batch was on the way): count those the
 * server already saved as uploaded; put the others back in the queue.
 */
async function settleSending() {
    const owner = ownerKey();
    if (!owner) return;
    const sending = (await allItems(owner)).filter(i => i.status === 'sending');
    if (!sending.length) return;
    const saved = [];
    const again = [];
    for (const item of sending) {
        let found = false;
        try {
            const res = await axios.get((window.baseUrl || '') + '/api/media', {
                params: { filter: serverName(item.name), page: 1, per_page: 20 }, progress: false,
            });
            const rows = (res.data && Array.isArray(res.data.data)) ? res.data.data : [];
            const after = Math.floor((item.sentAt || 0) / 1000) - 5;
            found = rows.some(r => {
                const m = /^(\d+)_(.*)$/.exec(String(r.name || ''));
                return m && m[2] === serverName(item.name) && Number(m[1]) >= after;
            });
        } catch (e) {
            found = false; // cannot check now: send again rather than lose it
        }
        (found ? saved : again).push(item);
    }
    if (saved.length) {
        meta = meta && meta.owner === owner ? meta : await getMeta(owner);
        meta.uploaded = (meta.uploaded || 0) + saved.length;
        meta.bytesDone = (meta.bytesDone || 0) + saved.reduce((n, i) => n + (i.size || 0), 0);
        await putMeta(meta);
        await tx(STORE, 'readwrite', store => { saved.forEach(i => store.delete(i.id)); });
        listeners.forEach(fn => { try { fn(saved.length); } catch (e) { /* listener error */ } });
    }
    if (again.length) await requeue(again);
    await refreshState();
}

async function markFailed(batch, error) {
    await tx(STORE, 'readwrite', store => {
        batch.forEach(i => { i.status = 'failed'; i.error = String(error || '').slice(0, 300); store.put(i); });
    });
}
