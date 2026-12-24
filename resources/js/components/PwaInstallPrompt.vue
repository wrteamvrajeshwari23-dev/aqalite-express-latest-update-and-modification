<template>
    <div v-if="visible" class="pwa-install" role="dialog" :aria-label="__('install_app', 'Install app')">
        <img class="pwa-install__icon" :src="icon" alt="" />
        <div class="pwa-install__text">
            <strong>{{ __('install_app', 'Install app') }}: {{ name }}</strong>
            <span>{{ __('add_panel_to_home_screen', 'Add the panel to your home screen for quick access.') }}</span>
        </div>
        <button type="button" class="pwa-install__btn" @click="install">{{ __('install', 'Install') }}</button>
        <button type="button" class="pwa-install__close" :aria-label="__('close')" @click="dismiss">&times;</button>
    </div>
</template>

<script>
const KEY = 'pwa_install_dismissed_at';
const SNOOZE_MS = 7 * 24 * 60 * 60 * 1000;

export default {
    name: 'PwaInstallPrompt',
    data() {
        // both come from Store Settings, written into the page head by welcome.blade.php
        return {
            event: null,
            visible: false,
            icon: document.querySelector('link[rel="apple-touch-icon"]')?.href || '/images/pwa-192.png',
            name: document.querySelector('meta[property="og:title"]')?.content || 'eMarket',
        };
    },
    mounted() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
        }
        window.addEventListener('beforeinstallprompt', this.onPrompt);
        if (window.__pwaPrompt) this.onPrompt(window.__pwaPrompt);
        window.addEventListener('appinstalled', () => { this.visible = false; this.event = null; });
        // installed from the header menu instead
        window.addEventListener('pwa-prompt-used', () => { this.visible = false; this.event = null; });
    },
    beforeUnmount() {
        window.removeEventListener('beforeinstallprompt', this.onPrompt);
    },
    methods: {
        onPrompt(e) {
            e.preventDefault();
            this.event = e;
            const at = Number(localStorage.getItem(KEY) || 0);
            this.visible = Date.now() - at > SNOOZE_MS;
        },
        async install() {
            if (!this.event) return;
            const ev = this.event;
            this.event = null;
            this.visible = false;
            window.__pwaPrompt = null;
            ev.prompt();
            await ev.userChoice;
            window.dispatchEvent(new CustomEvent('pwa-prompt-used'));
        },
        dismiss() {
            localStorage.setItem(KEY, String(Date.now()));
            this.visible = false;
        },
    },
};
</script>

<style scoped>
.pwa-install {
    position: fixed; left: 50%; bottom: 16px; transform: translateX(-50%); z-index: 2000;
    width: min(420px, calc(100vw - 24px));
    display: flex; align-items: center; gap: 12px; padding: 12px 14px;
    background: var(--ui-surface); color: var(--ui-text);
    border: 1px solid var(--ui-border-strong); border-radius: var(--ui-radius-lg); box-shadow: var(--ui-shadow);
}
.pwa-install__icon { width: 40px; height: 40px; border-radius: var(--ui-radius); flex: none; }
.pwa-install__text { display: flex; flex-direction: column; min-width: 0; font-size: 13px; color: var(--ui-text-muted); }
.pwa-install__text strong { color: var(--ui-heading); font-size: 14px; }
.pwa-install__btn {
    margin-inline-start: auto; padding: 6px 14px; border: 1px solid var(--theme-primary-500); border-radius: var(--ui-radius);
    background: var(--theme-primary-500); color: #fff; font-weight: 600;
}
.pwa-install__btn:hover { background: color-mix(in srgb, var(--theme-primary-500) 85%, #000); }
.pwa-install__close { border: 0; background: transparent; color: var(--ui-text-muted); font-size: 22px; line-height: 1; }
.pwa-install__close:hover { color: var(--ui-heading); }
</style>
