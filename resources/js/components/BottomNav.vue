<template>
    <teleport to="body">
        <nav v-if="visible" class="bottom-nav" :aria-label="__('main_menu', 'Main menu')">
            <template v-for="item in items" :key="item.key">
                <button v-if="item.key === 'search'" type="button" class="bottom-nav__item" @click="$eventBus.$emit('open-command-palette')">
                    <component :is="item.icon" :size="22" :stroke-width="1.8" aria-hidden="true" />
                    <span class="bottom-nav__label">{{ item.label }}</span>
                </button>
                <a v-else-if="item.href" :href="item.href" target="_blank" rel="noopener" class="bottom-nav__item">
                    <component :is="item.icon" :size="22" :stroke-width="1.8" aria-hidden="true" />
                    <span class="bottom-nav__label">{{ item.label }}</span>
                </a>
                <router-link v-else :to="item.to" class="bottom-nav__item" :class="{ 'is-active': isActive(item.to) }"
                    :aria-current="isActive(item.to) ? 'page' : null">
                    <span class="bottom-nav__icon">
                        <component :is="item.icon" :size="22" :stroke-width="1.8" aria-hidden="true" />
                        <span v-if="item.badge" class="bottom-nav__badge" :class="{ 'is-warn': item.warn }">{{ item.badge > 99 ? '99+' : item.badge }}</span>
                    </span>
                    <span class="bottom-nav__label">{{ item.label }}</span>
                </router-link>
            </template>
        </nav>
    </teleport>
</template>

<script>
import { markRaw } from 'vue';
import { Globe, MessageCircle, HeartPulse, Search } from 'lucide-vue-next';
import PanelContext from '../mixins/PanelContext';
import { chatEvents } from '../utils/chatNotifier';

// Pages that have their own bottom bar or a long form: the menu would sit on top of their buttons.
const HIDDEN_ON = /\/(create|edit|view|register)(\/|$)|\/point_of_sale/;

/**
 * Phones only (below 576px, custom-egrocer.scss): website, chat, System Status (admin) and search at the bottom of
 * the screen - the top bar actions that have no room there.
 */
export default {
    name: 'BottomNav',
    mixins: [PanelContext],
    props: {
        websiteUrl: { type: String, default: '' },
        // { error, warn } while System Status has something to report, else null
        status: { type: Object, default: null },
    },
    data() {
        return { chatEnabled: !!chatEvents.enabled, unread: chatEvents.unread || 0 };
    },
    computed: {
        visible() {
            return !HIDDEN_ON.test((this.$route && this.$route.path) || '');
        },
        items() {
            const chat = this.chatEnabled && this.panelCan('chat_list', 'seller_chat');
            const status = this.status || {};
            return [
                this.websiteUrl && { key: 'website', label: this.__('website', 'Website'), icon: markRaw(Globe), href: this.websiteUrl },
                chat && { key: 'chat', label: this.__('chat', 'Chat'), icon: markRaw(MessageCircle), to: this.panelPath('/chat'), badge: this.unread },
                this.isAdminPanel && { key: 'status', label: this.__('status', 'Status'), icon: markRaw(HeartPulse), to: '/system_status',
                    badge: status.error || status.warn || 0, warn: !status.error },
                { key: 'search', label: this.__('search', 'Search'), icon: markRaw(Search) },
            ].filter(Boolean);
        },
    },
    mounted() {
        // the header chat button asks the server; it says whether chat is on and how much is unread
        this.offEnabled = chatEvents.on('enabled', (on) => { this.chatEnabled = on; });
        this.offUnread = chatEvents.on('unread', (n) => { this.unread = n; });
    },
    beforeUnmount() {
        if (this.offEnabled) this.offEnabled();
        if (this.offUnread) this.offUnread();
    },
    methods: {
        isActive(path) {
            const current = (this.$route && this.$route.path) || '';
            return current === path || current.startsWith(path + '/');
        },
    },
};
</script>
