<template>
    <div v-if="visible" ref="root" class="hchat d-flex align-items-center" :class="{ show: open }">
        <!-- Same markup and classes as the notification bell, so it looks identical in light and dark -->
        <a class="header-icon-btn position-relative" :class="{ ring }" href="#" role="button" :aria-expanded="open"
            :title="tr('chat', 'Chat')" :aria-label="tr('chat', 'Chat') + (unread ? ' (' + unread + ')' : '')" @click.prevent="toggle">
            <i class="bi bi-chat-dots fs-5"></i>
            <span v-if="unread > 0" class="header-badge-count">{{ unread > 99 ? '99+' : unread }}</span>
        </a>

        <div v-if="open" class="hchat-pop" role="dialog" :aria-label="tr('chat', 'Chat')">
            <div class="hchat-head">
                <b>{{ tr('chat', 'Chat') }}</b>
                <span v-if="unread" class="hchat-pill">{{ unread > 99 ? '99+' : unread }} {{ tr('unread', 'unread') }}</span>
            </div>

            <div v-if="perm === 'default'" class="hchat-tip">
                <BellRing :size="16" />
                <span>{{ tr('chat_enable_notifications_hint', 'Get notified of new messages, even when this tab is in the background.') }}</span>
                <button type="button" class="btn btn-sm btn-primary" @click="enableNotify">{{ tr('turn_on', 'Turn on') }}</button>
            </div>
            <div v-else-if="perm === 'denied'" class="hchat-tip is-muted">
                <BellOff :size="16" />
                <span>{{ tr('chat_notifications_blocked', 'Notifications are blocked for this site. Allow them in the browser\'s site settings.') }}</span>
            </div>

            <div class="hchat-list">
                <div v-if="loading && !rows.length" class="hchat-empty"><b-spinner small /></div>
                <div v-else-if="!rows.length" class="hchat-empty">{{ tr('chat_no_conversations', 'No conversations yet.') }}</div>
                <button v-for="c in rows" :key="c.id" type="button" class="hchat-row" :class="{ 'is-unread': c.unread_count }" @click="go(c.id)">
                    <span class="hchat-avatar">
                        <img v-if="c.counterpart_image && !c.participants" :src="c.counterpart_image" alt="">
                        <template v-else>{{ initials(c.title) }}</template>
                    </span>
                    <span class="hchat-main">
                        <span class="hchat-top"><span class="hchat-name">{{ c.title }}</span><small>{{ ago(c.last_message_at) }}</small></span>
                        <span class="hchat-mid"><span class="hchat-last">{{ c.last_message || '—' }}</span>
                            <span v-if="c.unread_count" class="hchat-count">{{ c.unread_count }}</span></span>
                    </span>
                </button>
            </div>

            <div class="hchat-foot">
                <button type="button" class="hchat-sound" :aria-pressed="sound" @click="toggleSound">
                    <Volume2 v-if="sound" :size="16" /><VolumeX v-else :size="16" />
                    {{ sound ? tr('chat_sound_on', 'Sound on') : tr('chat_sound_off', 'Sound off') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-primary" @click="go()">{{ tr('open_chat', 'Open chat') }}</button>
            </div>
        </div>
    </div>
</template>

<script>
import axios from 'axios';
import { BellRing, BellOff, Volume2, VolumeX } from 'lucide-vue-next';
import {
    chatEvents, CHAT_PANELS, panelFromPath, soundOn, setSoundOn, playChime, notifyPermission, askNotifyPermission,
    showDesktop, claimMessage, baseline,
} from '../utils/chatNotifier';

const FAST = 15000; // tab in front
const SLOW = 45000; // tab hidden (browsers slow timers down anyway)

/**
 * Header quick chat (admin, seller and delivery boy panels): unread badge, recent chats, sound and notification
 * switches. Polls the unread count; on a new message it chimes and, when the tab is hidden or the window is not
 * focused, shows a desktop notification that opens the conversation. Hidden where chat is off or not permitted.
 */
export default {
    name: 'HeaderChatButton',
    components: { BellRing, BellOff, Volume2, VolumeX },
    data() {
        return { enabled: false, unread: 0, open: false, rows: [], loading: false, sound: soundOn(), perm: notifyPermission(), ring: false, started: false };
    },
    computed: {
        panel() { return panelFromPath((this.$route && this.$route.path) || window.location.pathname); },
        conf() { return CHAT_PANELS[this.panel]; },
        allowed() {
            if (this.panel === 'admin') return this.$can('chat_list');
            if (this.panel === 'seller') return this.$sellerCan ? this.$sellerCan('seller_chat') : true;
            return true;
        },
        visible() { return this.allowed && this.enabled; },
    },
    watch: {
        panel() { this.started = false; this.poll(); },
    },
    mounted() {
        if (!this.allowed) return;
        this.poll();
        this.offRead = chatEvents.on('read', () => this.pollSoon(400));
        this.onVisible = () => { if (!document.hidden) this.pollSoon(200); };
        this.onPush = () => this.pollSoon(100); // a Firebase push arrived while the tab is open
        this.onDocClick = (e) => { if (this.open && this.$refs.root && !this.$refs.root.contains(e.target)) this.open = false; };
        this.onKey = (e) => { if (e.key === 'Escape') this.open = false; };
        document.addEventListener('visibilitychange', this.onVisible);
        window.addEventListener('focus', this.onVisible);
        window.addEventListener('chat-push', this.onPush);
        document.addEventListener('click', this.onDocClick);
        document.addEventListener('keydown', this.onKey);
    },
    beforeUnmount() {
        clearTimeout(this.timer);
        if (this.offRead) this.offRead();
        document.removeEventListener('visibilitychange', this.onVisible);
        window.removeEventListener('focus', this.onVisible);
        window.removeEventListener('chat-push', this.onPush);
        document.removeEventListener('click', this.onDocClick);
        document.removeEventListener('keydown', this.onKey);
    },
    methods: {
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        initials(name) { return (name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase(); },
        ago(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            return d.toDateString() === new Date().toDateString() ? d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString([], { day: 'numeric', month: 'short' });
        },
        pollSoon(ms) { clearTimeout(this.timer); this.timer = setTimeout(() => this.poll(), ms); },
        poll() {
            clearTimeout(this.timer);
            if (!this.allowed) return;
            const panel = this.panel;
            axios.get(this.$apiUrl + this.conf.api + '/unread_count').then(r => {
                const d = (r.data && r.data.data) || {};
                if (panel !== this.panel) return;
                this.enabled = d.enabled !== false;
                const before = this.unread;
                this.unread = Number(d.unread || 0);
                chatEvents.emit('unread', this.unread); // side menu Chat badge
                chatEvents.unread = this.unread; // and the phone bottom menu, which may mount later
                chatEvents.enabled = this.enabled;
                chatEvents.emit('enabled', this.enabled);
                const latest = d.latest;
                if (!this.started) {
                    // First look after the page loads: what was already waiting is counted, not announced.
                    this.started = true;
                    if (latest) baseline(panel, latest.id);
                } else if (latest && claimMessage(panel, latest.id)) {
                    this.alert(latest);
                }
                if (this.open && this.unread !== before) this.loadRows();
            }).catch(() => { /* offline or no access: keep the last state */ }).finally(() => {
                this.timer = setTimeout(() => this.poll(), document.hidden ? SLOW : FAST);
            });
        },
        /** A new message: refresh the Chat page, chime, and a desktop notification when the user is elsewhere. */
        alert(msg) {
            chatEvents.emit('new', msg);
            const inFront = !document.hidden && document.hasFocus();
            const onChatPage = this.$route && this.$route.path === this.conf.path;
            if (inFront && onChatPage && chatEvents.viewing === msg.conversation_id) return; // already reading it
            playChime();
            this.ring = true;
            setTimeout(() => { this.ring = false; }, 1200);
            if (!inFront) {
                const url = this.conf.path + '?c=' + msg.conversation_id;
                showDesktop(msg, url, (u) => this.$router.push(u).catch(() => {}));
            }
        },
        toggle() {
            this.open = !this.open;
            if (this.open) { this.perm = notifyPermission(); this.loadRows(); }
        },
        loadRows() {
            this.loading = true;
            axios.get(this.$apiUrl + this.conf.api + '/conversations', { params: { limit: 6 } }).then(r => {
                this.rows = r.data && r.data.status === 1 ? (r.data.data || []) : [];
            }).catch(() => {}).finally(() => { this.loading = false; });
        },
        go(id) {
            this.open = false;
            this.$router.push(id ? { path: this.conf.path, query: { c: String(id) } } : this.conf.path).catch(() => {});
        },
        toggleSound() {
            this.sound = !this.sound;
            setSoundOn(this.sound);
            if (this.sound) playChime(true); // a preview, so the user hears what it sounds like
        },
        enableNotify() {
            askNotifyPermission().then(p => { this.perm = p; if (p === 'granted') playChime(); });
        },
    },
};
</script>

<style scoped>
.hchat { position: relative; }
/* Button and badge come from the header's own .header-icon-btn / .header-badge-count styles; only the ring is ours. */
.header-icon-btn.ring i { display: inline-block; animation: hchat-ring 0.9s ease; transform-origin: 50% 20%; }
@keyframes hchat-ring { 0%, 100% { transform: rotate(0); } 20% { transform: rotate(-14deg); } 40% { transform: rotate(12deg); } 60% { transform: rotate(-8deg); } 80% { transform: rotate(5deg); } }
@media (prefers-reduced-motion: reduce) { .header-icon-btn.ring i { animation: none; } }

.hchat-pop { position: absolute; top: calc(100% + 8px); inset-inline-end: 0; z-index: 1060; width: 340px; max-width: calc(100vw - 24px);
    background: var(--ui-surface); color: var(--ui-text); border: 1px solid var(--ui-border); border-radius: var(--ui-radius-lg, 14px);
    box-shadow: 0 14px 40px rgba(0, 0, 0, 0.18); overflow: hidden; }
.hchat-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px 14px; border-bottom: 1px solid var(--ui-border); }
.hchat-head b { color: var(--ui-heading); }
.hchat-pill { font-size: 0.72rem; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: var(--ui-primary-soft); color: var(--theme-primary-600); }
.hchat-tip { display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-bottom: 1px solid var(--ui-border); background: var(--ui-surface-muted); font-size: 0.8rem; color: var(--ui-text); }
.hchat-tip span { flex: 1; min-width: 0; }
.hchat-tip .btn { flex: none; }
.hchat-tip.is-muted { color: var(--ui-text-muted); }
.hchat-list { max-height: 330px; overflow-y: auto; }
.hchat-empty { padding: 26px 14px; text-align: center; color: var(--ui-text-muted); font-size: 0.875rem; }
.hchat-row { display: flex; align-items: center; gap: 10px; width: 100%; padding: 10px 14px; border: 0; border-bottom: 1px solid var(--ui-border);
    background: transparent; color: var(--ui-text); text-align: start; }
.hchat-row:last-child { border-bottom: 0; }
.hchat-row:hover { background: var(--ui-surface-muted); }
.hchat-row:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.hchat-avatar { flex: none; width: 36px; height: 36px; border-radius: 50%; overflow: hidden; display: grid; place-items: center;
    background: var(--ui-surface-muted); border: 1px solid var(--ui-border); color: var(--ui-text-muted); font-size: 0.75rem; font-weight: 700; }
.hchat-avatar img { width: 100%; height: 100%; object-fit: cover; }
.hchat-main { flex: 1; min-width: 0; display: grid; gap: 2px; }
.hchat-top, .hchat-mid { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-width: 0; }
.hchat-name { color: var(--ui-heading); font-weight: 600; font-size: 0.875rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.hchat-top small { flex: none; color: var(--ui-text-muted); font-size: 0.72rem; }
.hchat-last { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--ui-text-muted); font-size: 0.8rem; }
.hchat-row.is-unread .hchat-last { color: var(--ui-text); font-weight: 600; }
.hchat-count { flex: none; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; background: var(--theme-primary-500); color: #fff; font-size: 0.68rem; font-weight: 700; display: grid; place-items: center; }
.hchat-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 14px; border-top: 1px solid var(--ui-border); }
.hchat-sound { display: inline-flex; align-items: center; gap: 6px; border: 0; background: transparent; color: var(--ui-text-muted); font-size: 0.82rem; padding: 4px 6px; border-radius: 8px; }
.hchat-sound:hover { background: var(--ui-surface-muted); color: var(--ui-heading); }
@media (max-width: 575px) {
    .hchat { position: static; }
    .hchat-pop { position: fixed; top: 64px; inset-inline: 12px; width: auto; max-width: none; }
}
</style>
