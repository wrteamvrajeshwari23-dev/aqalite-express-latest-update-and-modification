<template>
    <div class="chat-page">
        <!-- Page head: title + start-a-chat actions (SnapBuy layout) -->
        <div class="chat-head-bar">
            <h3 class="chat-page-title">{{ tr('chat', 'Chat') }}</h3>
            <div v-if="!disabled" class="chat-actions">
                <span v-if="orderFilter" class="chat-filter">{{ tr('order', 'Order') }} #{{ orderFilter }}
                    <button type="button" :aria-label="tr('clear', 'Clear')" @click="clearOrderFilter"><X :size="14" /></button></span>
                <template v-if="side === 'admin'">
                    <button v-if="aiAvailable" type="button" class="btn btn-outline-primary" :title="tr('top_complaints', 'Top complaints')" @click="complaintsOpen = true"><TrendingUp :size="16" /><span>{{ tr('top_complaints', 'Top complaints') }}</span></button>
                    <button type="button" class="btn btn-primary" :title="tr('new_chat', 'New chat')" @click="openPicker('customer')"><Plus :size="16" /><span>{{ tr('new_chat', 'New chat') }}</span></button>
                </template>
                <template v-else>
                    <button type="button" class="btn btn-primary" :title="tr('contact_support', 'Contact support')" @click="openWith('admin')"><Headset :size="16" /><span>{{ tr('contact_support', 'Contact support') }}</span></button>
                    <button v-if="side === 'seller'" type="button" class="btn btn-outline-primary" :title="tr('chat_with_my_delivery_boy', 'Chat with my delivery boy')" @click="openPicker('delivery_boy')"><Bike :size="16" /><span>{{ tr('chat_with_my_delivery_boy', 'Chat with my delivery boy') }}</span></button>
                    <button v-if="side === 'delivery_boy'" type="button" class="btn btn-outline-primary" :title="tr('chat_with_my_seller', 'Chat with my seller')" @click="openPicker('seller')"><Store :size="16" /><span>{{ tr('chat_with_my_seller', 'Chat with my seller') }}</span></button>
                </template>
            </div>
        </div>

        <div v-if="disabled" class="card"><div class="card-body text-muted">{{ tr('chat_disabled_hint', 'Chat is switched off in Settings > Chat.') }}</div></div>

        <div v-else ref="shell" class="chat-shell" :class="{ 'show-thread': !!current }" :style="shellHeight ? { height: shellHeight + 'px' } : null">
            <!-- ============ Conversation list ============ -->
            <aside class="chat-list">
                <div class="chat-search">
                    <div class="chat-search-box">
                        <Search :size="16" class="chat-search-icon" aria-hidden="true" />
                        <input type="search" class="form-control chat-search-input" v-model="search" :placeholder="searchPlaceholder" :aria-label="tr('search', 'Search')" @input="searchSoon">
                    </div>
                </div>
                <div class="chat-tabs-wrap">
                    <button type="button" class="chat-tab-nav" :aria-label="tr('previous', 'Previous')" @click="scrollTabs(-1)"><ChevronLeft :size="16" class="flip" /></button>
                    <div ref="tabs" class="chat-tabs" role="tablist">
                        <button v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key" :class="{ on: tab === t.key }" @click="setTab(t.key)">
                            <component :is="t.icon" :size="14" />{{ t.label }}
                        </button>
                    </div>
                    <button type="button" class="chat-tab-nav" :aria-label="tr('next', 'Next')" @click="scrollTabs(1)"><ChevronRight :size="16" class="flip" /></button>
                </div>
                <div class="chat-list-scroll" @scroll.passive="onListScroll">
                    <template v-if="loadingInbox && !conversations.length">
                        <div v-for="n in 7" :key="'sk' + n" class="conv-item is-skeleton">
                            <span class="conv-avatar skel"></span>
                            <span class="flex-grow-1"><span class="skel skel-line" style="width:65%"></span><span class="skel skel-line" style="width:90%"></span><span class="skel skel-line" style="width:35%"></span></span>
                        </div>
                    </template>
                    <div v-else-if="!conversations.length" class="chat-list-empty">
                        <MessagesSquare :size="28" />
                        <span>{{ search ? tr('no_records_found', 'No records found') : tr('chat_no_conversations', 'No conversations yet.') }}</span>
                    </div>
                    <button v-for="c in conversations" :key="c.id" type="button" class="conv-item" :class="{ active: current && current.id === c.id }" @click="open(c)">
                        <span class="conv-avatar" :class="'is-' + (c.counterpart_type || 'admin')">
                            <img v-if="c.counterpart_image && !c.participants" :src="c.counterpart_image" alt="">
                            <ArrowLeftRight v-else-if="c.participants" :size="16" />
                            <template v-else>{{ initials(c.title) }}</template>
                        </span>
                        <span class="conv-main">
                            <span class="conv-top">
                                <span v-if="c.participants && c.participants.length > 1" class="conv-title">
                                    {{ c.participants[0].name }}<ArrowLeftRight :size="12" class="conv-swap" />{{ c.participants[1].name }}
                                </span>
                                <span v-else class="conv-title">{{ c.title }}</span>
                                <small class="conv-time">{{ ago(c.last_message_at) }}</small>
                            </span>
                            <span class="conv-mid">
                                <span class="conv-last">{{ c.last_message || '—' }}</span>
                                <span v-if="c.unread_count" class="conv-unread">{{ c.unread_count }}</span>
                            </span>
                            <span v-if="c.ai_tags && c.ai_tags.length" class="conv-tags" :title="c.ai_issue || ''">
                                <span v-for="t in c.ai_tags.slice(0, 2)" :key="t" class="conv-tag">{{ tagName(t) }}</span>
                            </span>
                            <small class="conv-type">{{ relationLabel(c) }}<template v-if="c.order_number"> · #{{ c.order_number }}</template><template v-if="c.admin_reading"> · <Eye :size="11" /> {{ tr('read_only', 'Read-only') }}</template></small>
                        </span>
                    </button>
                    <div v-if="loadingMore" class="conv-more"><b-spinner small /></div>
                </div>
            </aside>

            <!-- ============ Thread ============ -->
            <section class="chat-thread">
                <template v-if="current">
                    <header class="thread-header">
                        <button type="button" class="thread-back" :aria-label="tr('back', 'Back')" @click="current = null"><ChevronLeft :size="18" class="flip" /></button>
                        <span class="conv-avatar is-lg" :class="'is-' + (current.counterpart_type || 'admin')">
                            <img v-if="current.counterpart_image && !current.participants" :src="current.counterpart_image" alt="">
                            <ArrowLeftRight v-else-if="current.participants" :size="18" />
                            <template v-else>{{ initials(current.title) }}</template>
                        </span>
                        <div class="thread-title-wrap">
                            <div class="thread-title">
                                <template v-if="current.participants && current.participants.length > 1">
                                    <template v-for="(p, i) in current.participants" :key="p.type"><ArrowLeftRight v-if="i" :size="14" class="conv-swap" />{{ p.name }}</template>
                                </template>
                                <template v-else>{{ current.title }}</template>
                            </div>
                            <div class="thread-meta">
                                <span>{{ relationLabel(current) }}</span>
                                <router-link v-if="current.order_id && orderLink" :to="orderLink" class="chat-link"><Package :size="12" /> #{{ current.order_number || current.order_id }}</router-link>
                                <template v-for="c in headContacts" :key="c.key">
                                    <a v-if="c.href" :href="c.href" class="chat-link" :title="c.who"><component :is="c.icon" :size="12" />{{ c.value }}</a>
                                    <span v-else :title="c.who"><component :is="c.icon" :size="12" />{{ c.value }}</span>
                                </template>
                            </div>
                        </div>
                        <button v-if="aiAvailable" type="button" class="btn btn-outline-primary thread-ai-btn" :title="tr('ai_summarise', 'Summarise')" :disabled="!!ai.busy" @click="runAi('summary')">
                            <b-spinner v-if="ai.busy === 'summary'" small /><Sparkles v-else :size="16" /><span class="chat-btn-label">{{ tr('ai_summarise', 'Summarise') }}</span>
                        </button>
                    </header>

                    <div v-if="ai.summary" class="thread-summary-backdrop" aria-hidden="true" @click="ai.summary = ''"></div>
                    <div v-if="ai.summary" class="thread-summary" role="dialog" :aria-label="tr('ai_summary', 'AI summary')">
                        <div class="thread-summary-head"><b><Sparkles :size="14" /> {{ tr('ai_summary', 'AI summary') }}</b>
                            <button type="button" :aria-label="tr('close', 'Close')" @click="ai.summary = ''"><X :size="14" /></button></div>
                        <p>{{ ai.summary }}</p>
                    </div>

                    <div ref="scroller" class="thread-body" @scroll.passive="onThreadScroll">
                        <div v-if="loadingOlder" class="text-center py-2"><b-spinner small /></div>
                        <template v-for="g in groupedMessages" :key="g.key">
                            <div class="date-sep"><span>{{ g.label }}</span></div>
                            <div v-for="m in g.items" :key="m.id" :id="'chat-msg-' + m.id" class="msg-row" :class="{ mine: isMine(m), 'is-flash': flashId === m.id, 'show-actions': actionsId === m.id }" @click="toggleActions(m)">
                                <div v-if="(!m.is_deleted && current.can_write) || m.can_edit || m.can_delete" class="msg-actions">
                                    <button v-if="!m.is_deleted && current.can_write" type="button" class="msg-action" :title="tr('chat_reply', 'Reply')" :aria-label="tr('chat_reply', 'Reply')" @click="startReply(m)"><Reply :size="15" /></button>
                                    <button v-if="m.can_edit && current.can_write" type="button" class="msg-action" :title="tr('chat_edit_message', 'Edit message')" :aria-label="tr('chat_edit_message', 'Edit message')" @click="startEdit(m)"><Pencil :size="15" /></button>
                                    <button v-if="m.can_delete" type="button" class="msg-action is-danger" :title="tr('chat_delete_message', 'Delete message')" :aria-label="tr('chat_delete_message', 'Delete message')" @click="deleteMessage(m)"><Trash2 :size="15" /></button>
                                </div>
                                <div class="msg-col">
                                    <small v-if="showSender(m)" class="msg-sender">{{ m.sender_name }}<span class="msg-role">· {{ roleLabel(m.sender_type) }}</span></small>
                                    <!-- Quoted message of a reply (attachments: above the bubble; text: inside it) -->
                                    <button v-if="m.reply_to && !m.is_deleted && m.attachment_url" type="button" class="reply-quote is-outside" @click="jumpTo(m.reply_to.id)">
                                        <b>{{ quoteName(m.reply_to) }}</b><span>{{ quoteText(m.reply_to) }}</span>
                                    </button>
                                    <!-- Deleted by its writer -->
                                    <div v-if="m.is_deleted" class="msg-bubble is-deleted">
                                        <span class="msg-text"><Ban :size="14" />{{ tr('chat_message_deleted', 'This message was deleted') }}</span>
                                        <small class="msg-time">{{ time(m.created_at) }}</small>
                                    </div>
                                    <!-- File removed from storage -->
                                    <div v-else-if="m.attachment_type && !m.attachment_url" class="msg-bubble is-deleted">
                                        <span class="msg-text"><Ban :size="14" />{{ tr('chat_file_unavailable', 'File no longer available') }}</span>
                                        <small class="msg-time">{{ time(m.created_at) }}</small>
                                    </div>
                                    <!-- Image -->
                                    <div v-else-if="m.attachment_type === 'image'" class="media-bubble">
                                        <a :href="m.attachment_url" target="_blank" rel="noopener"><img :src="m.attachment_url" alt="" class="msg-img" loading="lazy" @load="keepBottom"></a>
                                        <span class="media-time">{{ time(m.created_at) }}<message-ticks v-if="isMine(m)" :read="!!m.read_at" :label="m.read_at ? tr('chat_read', 'Read') : tr('chat_sent', 'Sent')" /></span>
                                    </div>
                                    <!-- Video -->
                                    <div v-else-if="m.attachment_type === 'video'" class="media-bubble">
                                        <video controls preload="metadata" :src="m.attachment_url" class="msg-video"></video>
                                        <span class="media-time">{{ time(m.created_at) }}<message-ticks v-if="isMine(m)" :read="!!m.read_at" :label="m.read_at ? tr('chat_read', 'Read') : tr('chat_sent', 'Sent')" /></span>
                                    </div>
                                    <!-- Audio -->
                                    <div v-else-if="m.attachment_type === 'audio'" class="msg-bubble audio-bubble">
                                        <audio controls preload="metadata" :src="m.attachment_url" class="msg-audio"></audio>
                                        <small class="msg-time">{{ time(m.created_at) }}<message-ticks v-if="isMine(m)" :read="!!m.read_at" :label="m.read_at ? tr('chat_read', 'Read') : tr('chat_sent', 'Sent')" /></small>
                                    </div>
                                    <!-- Document -->
                                    <div v-else-if="m.attachment_url" class="msg-bubble file-bubble">
                                        <a :href="m.attachment_url" target="_blank" rel="noopener" class="file-card" :download="m.attachment_name || ''">
                                            <span class="file-icon"><FileText :size="20" /></span>
                                            <span class="file-meta"><b>{{ m.attachment_name || tr('file', 'File') }}</b><small>{{ fileExt(m) }}<template v-if="m.attachment_size"> · {{ fileSize(m.attachment_size) }}</template></small></span>
                                            <Download :size="16" class="file-dl" />
                                        </a>
                                        <small class="msg-time">{{ time(m.created_at) }}<message-ticks v-if="isMine(m)" :read="!!m.read_at" :label="m.read_at ? tr('chat_read', 'Read') : tr('chat_sent', 'Sent')" /></small>
                                    </div>
                                    <!-- Text -->
                                    <div v-else class="msg-bubble">
                                        <button v-if="m.reply_to" type="button" class="reply-quote" @click="jumpTo(m.reply_to.id)">
                                            <b>{{ quoteName(m.reply_to) }}</b><span>{{ quoteText(m.reply_to) }}</span>
                                        </button>
                                        <span class="msg-text">{{ m.message }}</span>
                                        <small class="msg-time"><span v-if="m.is_edited">{{ tr('chat_edited', 'Edited') }} ·</span>{{ time(m.created_at) }}<message-ticks v-if="isMine(m)" :read="!!m.read_at" :label="m.read_at ? tr('chat_read', 'Read') : tr('chat_sent', 'Sent')" /></small>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <div v-if="!messages.length && !loadingThread" class="thread-no-msgs">{{ tr('chat_say_hello', 'No messages yet. Say hello!') }}</div>
                    </div>

                    <!-- Admin reading someone else's chat / closed chat -->
                    <div v-if="!current.can_write" class="thread-readonly">
                        <Eye v-if="current.admin_reading" :size="15" /><Lock v-else :size="15" />
                        {{ current.admin_reading ? tr('chat_admin_reading_hint', 'You are reading this chat as admin. Only its participants can write here.') : readOnlyText(current.read_only_reason) }}
                    </div>
                    <template v-else>
                        <!-- Picked files, before sending -->
                        <div v-if="pending.length" class="pending-strip">
                            <div v-for="(p, i) in pending" :key="p.key" class="pending-item" :class="'is-' + p.kind">
                                <img v-if="p.kind === 'image'" :src="p.preview" alt="">
                                <template v-else><component :is="kindIcon(p.kind)" :size="16" /><span class="pending-name">{{ p.file.name }}</span></template>
                                <button type="button" class="pending-remove" :aria-label="tr('remove', 'Remove')" @click="removePending(i)"><X :size="12" /></button>
                            </div>
                        </div>
                        <div v-if="replyingTo && !editing" class="edit-bar reply-bar">
                            <Reply :size="15" /><span><b>{{ tr('chat_replying_to', 'Replying to') }} {{ quoteName(replyingTo) }}</b><small>{{ quoteText(replyingTo) }}</small></span>
                            <button type="button" :aria-label="tr('cancel', 'Cancel')" @click="replyingTo = null"><X :size="14" /></button>
                        </div>
                        <div v-if="editing" class="edit-bar">
                            <Pencil :size="15" /><span><b>{{ tr('chat_edit_message', 'Edit message') }}</b><small>{{ editing.message }}</small></span>
                            <button type="button" :aria-label="tr('cancel', 'Cancel')" @click="cancelEdit"><X :size="14" /></button>
                        </div>
                        <form class="thread-input" @submit.prevent="send">
                            <input ref="pick_image" type="file" accept="image/jpeg,image/png,image/gif,image/webp" multiple class="d-none" @change="onPick($event, 'image')">
                            <input ref="pick_audio" type="file" accept="audio/*,.mp3,.m4a,.aac,.ogg,.opus,.wav,.amr" multiple class="d-none" @change="onPick($event, 'audio')">
                            <input ref="pick_video" type="file" accept="video/*,.mp4,.mov,.webm,.3gp,.mkv,.avi" multiple class="d-none" @change="onPick($event, 'video')">
                            <input ref="pick_file" type="file" :accept="docAccept" multiple class="d-none" @change="onPick($event, 'file')">
                            <!-- Phones: the attach buttons and the AI tone fold into one menu so the text box keeps its width -->
                            <div v-if="attachmentsOn || aiAvailable" class="attach-menu-wrap d-md-none">
                                <button type="button" class="chat-tool" :aria-expanded="attachMenu" :title="attachmentsOn ? tr('attach_file', 'Attach') : tr('ai_tone', 'Tone')" :aria-label="attachmentsOn ? tr('attach_file', 'Attach') : tr('ai_tone', 'Tone')" @click="attachMenu = !attachMenu"><Plus :size="20" /></button>
                                <div v-if="attachMenu" class="attach-menu" @click="attachMenu = false">
                                    <template v-if="attachmentsOn">
                                        <button v-for="k in attachKinds" :key="k.kind" type="button" @click="$refs['pick_' + k.kind].click()"><component :is="k.icon" :size="16" />{{ k.label }}</button>
                                    </template>
                                    <div v-if="aiAvailable" class="attach-tones" role="group" :aria-label="tr('ai_tone', 'Tone')">
                                        <span class="attach-tones-label">{{ tr('ai_tone', 'Tone') }}</span>
                                        <button v-for="o in toneOptions" :key="o.id" type="button" class="tone-chip" :class="{ on: ai.tone === o.id }" :aria-pressed="ai.tone === o.id" @click="ai.tone = o.id">{{ o.name }}</button>
                                    </div>
                                </div>
                            </div>
                            <template v-if="attachmentsOn">
                                <button v-for="k in attachKinds" :key="k.kind" type="button" class="chat-tool d-none d-md-grid" :title="k.label" :aria-label="k.label" @click="$refs['pick_' + k.kind].click()"><component :is="k.icon" :size="19" /></button>
                            </template>
                            <app-select v-if="aiAvailable" v-model="ai.tone" :options="toneOptions" :allow-empty="false" :searchable="false" size="sm" class="chat-tone d-none d-md-block" :placeholder="tr('ai_tone', 'Tone')" :title="tr('ai_tone', 'Tone')" />
                            <button v-if="aiAvailable" type="button" class="chat-tool" :disabled="!!ai.busy" :title="tr('ai_suggest_reply', 'Suggest a reply')" :aria-label="tr('ai_suggest_reply', 'Suggest a reply')" @click="runAi('reply')">
                                <b-spinner v-if="ai.busy === 'reply'" small /><Sparkles v-else :size="19" /></button>
                            <div class="chat-input">
                                <textarea ref="input" v-model="text" rows="1" :placeholder="tr('type_a_message', 'Type a message') + '…'" @input="growInput" @keydown.enter.exact.prevent="send" @keydown.esc="replyingTo = null"></textarea>
                            </div>
                            <button v-if="aiAvailable && text.trim()" type="button" class="chat-tool" :disabled="!!ai.busy" :title="tr('ai_improve', 'Improve my message')" :aria-label="tr('ai_improve', 'Improve my message')" @click="runAi('improve')">
                                <b-spinner v-if="ai.busy === 'improve'" small /><WandSparkles v-else :size="19" /></button>
                            <button type="submit" class="chat-send" :disabled="sending || (!text.trim() && (!!editing || !pending.length))" :title="tr('send', 'Send')" :aria-label="tr('send', 'Send')">
                                <b-spinner v-if="sending" small /><Send v-else :size="18" class="flip" /></button>
                        </form>
                    </template>
                </template>
                <div v-else class="thread-empty">
                    <span class="thread-empty-art"><MessagesSquare :size="40" /></span>
                    <h5>{{ tr('chat_pick_conversation_title', 'Select a conversation') }}</h5>
                    <p>{{ side === 'admin' ? tr('chat_pick_conversation_admin', 'Pick a chat on the left. You can read every conversation; you write in your own support chats.') : tr('chat_pick_conversation', 'Choose a conversation.') }}</p>
                </div>
            </section>
        </div>

        <!-- New chat: pick who to write to -->
        <b-modal v-model="picker.show" fullscreen="sm-down" scrollable :title="side === 'admin' ? tr('new_chat', 'New chat') : (side === 'delivery_boy' ? tr('chat_with_my_seller', 'Chat with my seller') : tr('chat_with_my_delivery_boy', 'Chat with my delivery boy'))" no-footer no-fade>
            <div v-if="side === 'admin'" class="picker-tabs">
                <button v-for="t in pickerTypes" :key="t.key" type="button" :class="{ on: picker.type === t.key }" @click="picker.type = t.key; searchPeople()">{{ t.label }}</button>
            </div>
            <input type="search" class="form-control mb-2" v-model="picker.search" :placeholder="tr('search', 'Search')" @input="searchPeopleSoon">
            <div class="picker-list">
                <div v-if="picker.loading" class="chat-list-empty"><b-spinner small /></div>
                <div v-else-if="!picker.rows.length" class="chat-list-empty">{{ tr('no_results', 'No results') }}</div>
                <button v-for="p in picker.rows" :key="p.id" type="button" class="conv-item" @click="startWith(p)">
                    <span class="conv-avatar">{{ initials(p.name) }}</span>
                    <span class="conv-main"><span class="conv-title">{{ p.name }}</span><small class="conv-type">#{{ p.id }}</small></span>
                </button>
            </div>
        </b-modal>
        <chat-complaints-report v-if="side === 'admin'" v-model="complaintsOpen" :base="base" />
    </div>
</template>

<script>
import axios from 'axios';
import {
    Search, Plus, X, ChevronLeft, ChevronRight, MessagesSquare, ArrowLeftRight, Headset, Bike, Store, User, Users, Truck,
    Image as ImageIcon, Mic, Video, Paperclip, Send, Sparkles, WandSparkles, Phone, Mail, Download, Eye, Lock, Package,
    FileText, CheckCheck, TrendingUp, Trash2, Ban, Pencil, Reply,
} from 'lucide-vue-next';
import MessageTicks from './MessageTicks.vue';
import { chatEvents } from '../../utils/chatNotifier';
import ChatComplaintsReport from '../../components/ChatComplaintsReport.vue';

/**
 * Chat for the admin, seller and delivery boy panels (route meta chatApi / chatSide), laid out like SnapBuy's.
 * Admins read every conversation (their own support chats, and read-only every order chat between customers, sellers
 * and delivery boys). Messages carry text, images, videos, audio and documents.
 * ?c=<conversation id> opens that conversation (notification taps); ?with=&id=&order_id= starts one.
 */
export default {
    components: {
        Search, Plus, X, ChevronLeft, ChevronRight, MessagesSquare, ArrowLeftRight, Headset, Bike, Store, User, Users, Truck,
        ImageIcon, Mic, Video, Paperclip, Send, Sparkles, WandSparkles, Phone, Mail, Download, Eye, Lock, Package, FileText, CheckCheck, TrendingUp, Trash2, Ban, Pencil, Reply, MessageTicks, ChatComplaintsReport,
    },
    data() {
        return {
            disabled: false, aiAvailable: false, attachmentsOn: true, limits: {}, maxAttachments: 10,
            tab: 'all', search: '', searchTimer: null, conversations: [], total: 0, loadingInbox: false, loadingMore: false,
            current: null, messages: [], hasOlder: false, loadingOlder: false, loadingThread: false,
            text: '', pending: [], sending: false, editing: null, replyingTo: null, flashId: null, actionsId: null, draft: '', attachMenu: false,
            ai: { busy: '', summary: '', tone: 'friendly' }, aiTones: ['friendly', 'formal', 'short', 'urgent', 'festive'], complaintsOpen: false, timers: [], orderFilter: null, shellHeight: 0,
            picker: { show: false, type: 'customer', search: '', rows: [], loading: false, timer: null },
        };
    },
    computed: {
        toneOptions() { return this.aiTones.map(t => ({ id: t, name: this.tr('ai_tone_' + t, t.charAt(0).toUpperCase() + t.slice(1)) })); },
        base() { return this.$apiUrl + (this.$route.meta.chatApi || '/chat'); },
        side() { return this.$route.meta.chatSide || 'admin'; },
        searchPlaceholder() {
            return this.tr('chat_search_placeholder', 'Search name, email, phone or order');
        },
        tabs() {
            const t = (key, label, icon) => ({ key, label, icon });
            if (this.side === 'admin') {
                return [
                    t('all', this.tr('all', 'All'), 'MessagesSquare'),
                    t('support', this.tr('chat_support', 'Support'), 'Headset'),
                    t('admin_customer', this.tr('customers', 'Customers'), 'User'),
                    t('admin_seller', this.tr('sellers', 'Sellers'), 'Store'),
                    t('admin_delivery_boy', this.tr('delivery_boys', 'Delivery boys'), 'Bike'),
                    t('customer_seller', this.tr('chat_tab_customer_seller', 'Customer ⇄ Seller'), 'Users'),
                    t('customer_delivery_boy', this.tr('chat_tab_customer_delivery_boy', 'Customer ⇄ Delivery boy'), 'Truck'),
                    t('seller_delivery_boy', this.tr('chat_tab_seller_delivery_boy', 'Seller ⇄ Delivery boy'), 'ArrowLeftRight'),
                ];
            }
            if (this.side === 'seller') {
                return [t('all', this.tr('all', 'All'), 'MessagesSquare'), t('admin_seller', this.tr('support', 'Support'), 'Headset'),
                    t('customer_seller', this.tr('customers', 'Customers'), 'User'), t('seller_delivery_boy', this.tr('delivery_boys', 'Delivery boys'), 'Bike')];
            }
            return [t('all', this.tr('all', 'All'), 'MessagesSquare'), t('admin_delivery_boy', this.tr('support', 'Support'), 'Headset'),
                t('customer_delivery_boy', this.tr('customers', 'Customers'), 'User'), t('seller_delivery_boy', this.tr('sellers', 'Sellers'), 'Store')];
        },
        attachKinds() {
            return [
                { kind: 'image', icon: 'ImageIcon', label: this.tr('attach_image', 'Image') },
                { kind: 'audio', icon: 'Mic', label: this.tr('attach_audio', 'Audio') },
                { kind: 'video', icon: 'Video', label: this.tr('attach_video', 'Video') },
                { kind: 'file', icon: 'Paperclip', label: this.tr('attach_document', 'Document') },
            ];
        },
        docAccept() {
            const ext = (this.limits.file && this.limits.file.ext) || ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'ppt', 'pptx', 'odt', 'ods', 'rtf', 'zip'];
            return ext.map(e => '.' + e).join(',');
        },
        /** Messages under date separators (Today / Yesterday / date). */
        groupedMessages() {
            const groups = [];
            const today = new Date().toDateString();
            const yesterday = new Date(Date.now() - 86400000).toDateString();
            this.messages.forEach(m => {
                const d = m.created_at ? new Date(m.created_at) : new Date();
                const key = d.toDateString();
                let g = groups[groups.length - 1];
                if (!g || g.key !== key) {
                    const label = key === today ? this.tr('today', 'Today') : (key === yesterday ? this.tr('yesterday', 'Yesterday') : d.toLocaleDateString([], { day: 'numeric', month: 'short', year: 'numeric' }));
                    g = { key, label, items: [] };
                    groups.push(g);
                }
                g.items.push(m);
            });
            return groups;
        },
        /** Phone / email in the header, as Settings > Chat allows (the server sends only what may be seen). */
        headContacts() {
            const c = this.current || {};
            const people = c.participants && c.participants.length ? c.participants : [{ type: c.counterpart_type, name: c.title, mobile: c.counterpart_mobile, email: c.counterpart_email }];
            const out = [];
            const full = v => v && v.indexOf('*') === -1;
            people.forEach(p => {
                if (p.mobile) out.push({ key: p.type + 'm', icon: 'Phone', value: p.mobile, who: p.name, href: full(p.mobile) ? 'tel:' + p.mobile.replace(/\s+/g, '') : '' });
                if (p.email) out.push({ key: p.type + 'e', icon: 'Mail', value: p.email, who: p.name, href: full(p.email) ? 'mailto:' + p.email : '' });
            });
            return out;
        },
        orderLink() {
            const id = this.current && this.current.order_id;
            if (!id) return null;
            return this.side === 'seller' ? '/seller/orders/view/' + id : (this.side === 'delivery_boy' ? '/delivery_boy/orders/view/' + id : '/orders/view/' + id);
        },
        pickerTypes() {
            return [{ key: 'customer', label: this.tr('customer', 'Customer') }, { key: 'seller', label: this.tr('seller', 'Seller') }, { key: 'delivery_boy', label: this.tr('delivery_boy', 'Delivery boy') }];
        },
    },
    created() {
        this.loadStatus();
        const q = this.$route.query;
        if (q.order_id && !q.with) this.orderFilter = Number(q.order_id);
        this.loadInbox();
        if (q.with) this.openWith(q.with, q.id, q.order_id);
        else if (q.c) this.openById(Number(q.c));
        this.timers.push(setInterval(() => { if (!document.hidden) this.loadInbox(false, true); }, 20000));
        this.timers.push(setInterval(() => { if (!document.hidden && this.current) this.refreshThread(); }, 6000));
        // The header notifier saw a new message: refresh at once instead of waiting for the next poll.
        this.offNew = chatEvents.on('new', () => { this.loadInbox(false, true); if (this.current) this.refreshThread(); });
    },
    mounted() {
        // The chat fills the screen below the page title, so the page itself never scrolls (only the list and the thread do).
        this.fit = () => cancelAnimationFrame(this.fitFrame) || (this.fitFrame = requestAnimationFrame(() => this.fitHeight()));
        window.addEventListener('resize', this.fit);
        window.addEventListener('orientationchange', this.fit);
        if (window.visualViewport) window.visualViewport.addEventListener('resize', this.fit); // mobile keyboard
        this.closeMenu = (e) => { if (this.attachMenu && !(e.target.closest && e.target.closest('.attach-menu-wrap'))) this.attachMenu = false; };
        document.addEventListener('click', this.closeMenu);
        window.scrollTo(0, 0);
        this.$nextTick(this.fit);
        setTimeout(this.fit, 300);
    },
    beforeUnmount() {
        this.timers.forEach(clearInterval);
        if (this.offNew) this.offNew();
        chatEvents.viewing = null;
        window.removeEventListener('resize', this.fit);
        window.removeEventListener('orientationchange', this.fit);
        if (window.visualViewport) window.visualViewport.removeEventListener('resize', this.fit);
        document.removeEventListener('click', this.closeMenu);
        cancelAnimationFrame(this.fitFrame);
        this.pending.forEach(p => p.preview && URL.revokeObjectURL(p.preview));
    },
    watch: {
        disabled() { this.$nextTick(this.fit); },
        orderFilter() { this.$nextTick(this.fit); },
        // The open conversation: the notifier stays quiet for it while this tab is in front.
        current(c) { chatEvents.viewing = c ? c.id : null; },
        // Opened again from a button or a notification while already on this page.
        '$route.query'(q) {
            if (q.with) this.openWith(q.with, q.id, q.order_id);
            else if (q.c && (!this.current || this.current.id !== Number(q.c))) this.openById(Number(q.c));
            else if (q.order_id && Number(q.order_id) !== this.orderFilter) { this.orderFilter = Number(q.order_id); this.loadInbox(); }
        },
    },
    methods: {
        /** The language selected in the panel's language menu: the AI answers in it only. */
        panelLang() {
            try { return localStorage.getItem('lang') || window.appLocale || 'en'; } catch (e) { return window.appLocale || 'en'; }
        },
        tr(key, fallback) { const v = this.__(key); return v && v !== key ? v : fallback; },
        initials(name) { return (name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase(); },
        ago(iso) { if (!iso) return ''; const d = new Date(iso); return d.toDateString() === new Date().toDateString() ? this.time(iso) : d.toLocaleDateString([], { day: 'numeric', month: 'short' }); },
        time(iso) { return iso ? new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : ''; },
        /** Right-hand side: my own messages; an admin reading someone else's chat sees its second party on the right. */
        isMine(m) {
            const c = this.current;
            if (c && c.admin_reading && c.participants && c.participants.length > 1) return m.sender_type === c.participants[1].type;
            return m.sender_type === this.side;
        },
        showSender(m) { return (this.current && this.current.admin_reading) || !this.isMine(m); },
        roleLabel(type) {
            const fb = { admin: 'Support', customer: 'Customer', seller: 'Seller', delivery_boy: 'Delivery boy' };
            return this.tr(type === 'admin' ? 'support' : type, fb[type] || type);
        },
        relationLabel(c) {
            const map = { admin_customer: ['chat_support_customer', 'Support · Customer'], admin_seller: ['chat_support_seller', 'Support · Seller'], admin_delivery_boy: ['chat_support_delivery_boy', 'Support · Delivery boy'],
                customer_seller: ['chat_order_chat', 'Order chat'], customer_delivery_boy: ['chat_delivery_chat', 'Delivery chat'], seller_delivery_boy: ['chat_pickup_chat', 'Pickup chat'] };
            const [k, fb] = map[c.relation] || ['chat', 'Chat'];
            if (this.side !== 'admin' && c.relation && c.relation.startsWith('admin_')) return this.tr('support', 'Support');
            return this.tr(k, fb);
        },
        readOnlyText(reason) {
            const fb = { chat_admin_read_only: 'Admins can read order chats but not write in them.', chat_closed: 'This conversation is closed.', chat_closed_order_finished: 'The order is finished, so this chat is read-only.', chat_disabled: 'This chat type is switched off.' };
            return this.tr(reason, fb[reason] || 'Read-only');
        },
        fileExt(m) { const n = m.attachment_name || m.attachment_url || ''; const e = n.split('?')[0].split('.').pop(); return e && e.length <= 5 ? e.toUpperCase() : this.tr('file', 'File'); },
        fileSize(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; },
        kindIcon(kind) { return { video: 'Video', audio: 'Mic', file: 'FileText' }[kind] || 'ImageIcon'; },
        loadStatus() {
            axios.get(this.base + '/unread_count').then(r => {
                const d = r.data && r.data.data; if (!d) return;
                this.disabled = d.enabled === false; this.aiAvailable = !!d.ai_available; if (Array.isArray(d.ai_tones) && d.ai_tones.length) this.aiTones = d.ai_tones; this.attachmentsOn = d.attachments !== false;
                this.limits = d.attachment_limits || {}; this.maxAttachments = d.max_attachments || 10;
            }).catch(() => {});
        },
        setTab(key) { this.tab = key; this.loadInbox(); },
        scrollTabs(dir) { const el = this.$refs.tabs; if (el) el.scrollBy({ left: dir * 160 * (document.dir === 'rtl' ? -1 : 1), behavior: 'smooth' }); },
        searchSoon() { clearTimeout(this.searchTimer); this.searchTimer = setTimeout(() => this.loadInbox(), 350); },
        onListScroll(e) {
            const el = e.target;
            if (!this.loadingMore && !this.loadingInbox && this.conversations.length < this.total && el.scrollTop + el.clientHeight > el.scrollHeight - 120) this.loadInbox(true);
        },
        loadInbox(more = false, silent = false) {
            if (more) this.loadingMore = true; else if (!silent) this.loadingInbox = true;
            const params = { limit: 20, offset: more ? this.conversations.length : 0 };
            if (this.tab !== 'all') params.relation = this.tab;
            if (this.orderFilter) params.order_id = this.orderFilter;
            if (this.search.trim()) params.search = this.search.trim();
            if (silent && this.conversations.length > 20) params.limit = Math.min(50, this.conversations.length);
            axios.get(this.base + '/conversations', { params }).then(r => {
                if (r.data.status !== 1) { if (r.data.message === 'chat_disabled') this.disabled = true; return; }
                const rows = r.data.data || [];
                this.conversations = more ? this.conversations.concat(rows.filter(x => !this.conversations.some(c => c.id === x.id))) : rows;
                // A chat just opened from a button (no messages yet, or opened while this list was still loading) stays listed.
                const cur = this.current;
                if (!more && cur && cur.id && cur.relation && !this.search.trim() && !this.orderFilter && !this.conversations.some(c => c.id === cur.id)
                    && (this.tab === 'all' || this.tab === cur.relation || (this.tab === 'orders' && !String(cur.relation).startsWith('admin_')) || (this.tab === 'support' && String(cur.relation).startsWith('admin_')))) {
                    this.conversations.unshift(cur);
                }
                this.total = r.data.total || rows.length;
                if (this.current) { const fresh = this.conversations.find(c => c.id === this.current.id); if (fresh) this.current = Object.assign({}, this.current, fresh); }
            }).catch(() => {}).finally(() => { this.loadingInbox = false; this.loadingMore = false; });
        },
        openWith(withSide, id, orderId) {
            axios.post(this.base + '/open', { with: withSide, id: id || undefined, order_id: orderId || undefined }).then(r => {
                if (r.data.status === 1) {
                    const c = r.data.data;
                    if (!this.conversations.find(x => x.id === c.id)) this.conversations.unshift(c);
                    this.open(c);
                } else { this.showError(this.tr(r.data.message, r.data.message)); }
            }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong!')));
        },
        /** Open a conversation by id (from a notification); the server checks the caller may read it. */
        openById(id) {
            if (!id) return;
            const row = this.conversations.find(x => x.id === id);
            this.open(row || { id, title: '', relation: '', can_write: false });
        },
        clearOrderFilter() { this.orderFilter = null; this.$router.replace({ query: {} }); this.loadInbox(); },
        openPicker(type) { this.picker.type = type; this.picker.search = ''; this.picker.rows = []; this.picker.show = true; this.searchPeople(); },
        searchPeopleSoon() { clearTimeout(this.picker.timer); this.picker.timer = setTimeout(() => this.searchPeople(), 300); },
        searchPeople() {
            this.picker.loading = true;
            axios.get(this.base + '/people', { params: { type: this.picker.type, search: this.picker.search || undefined } }).then(r => {
                this.picker.rows = r.data.status === 1 ? (r.data.data || []) : [];
            }).catch(() => { this.picker.rows = []; }).finally(() => { this.picker.loading = false; });
        },
        startWith(person) { this.picker.show = false; this.openWith(this.picker.type, person.id); },
        open(c) {
            if (this.current && this.current.id !== c.id) { this.cancelEdit(); this.clearPending(); this.replyingTo = null; }
            this.current = c; this.messages = []; this.ai.summary = ''; this.hasOlder = false; this.loadingThread = true;
            this.fetchMessages().then(ok => {
                if (ok === false) { this.current = null; this.showError(this.tr('chat_not_found', 'Conversation not found.')); return; }
                const row = this.conversations.find(x => x.id === c.id); if (row) row.unread_count = 0;
                chatEvents.emit('read');
            }).finally(() => { this.loadingThread = false; });
        },
        fetchMessages(beforeId = null) {
            const id = this.current.id;
            return axios.get(this.base + '/messages', { params: { conversation_id: id, limit: 30, before_id: beforeId || undefined } }).then(r => {
                if (!this.current || this.current.id !== id) return true;
                if (r.data.status !== 1) return false;
                const rows = (r.data.data.messages || []).slice().reverse();
                if (!beforeId) this.current = Object.assign({}, this.current, r.data.data.conversation);
                this.hasOlder = (r.data.data.messages || []).length === 30;
                if (beforeId) {
                    const el = this.$refs.scroller; const before = el ? el.scrollHeight : 0;
                    this.messages = rows.concat(this.messages);
                    this.$nextTick(() => { if (el) el.scrollTop = el.scrollHeight - before; }); // stay on the same message
                } else {
                    this.messages = rows;
                    this.$nextTick(this.scrollDown);
                }
                return true;
            });
        },
        refreshThread() {
            const id = this.current.id;
            const lastId = this.messages.length ? this.messages[this.messages.length - 1].id : 0;
            axios.get(this.base + '/messages', { params: { conversation_id: id, limit: 30 } }).then(r => {
                if (r.data.status !== 1 || !this.current || this.current.id !== id) return;
                const rows = (r.data.data.messages || []).slice().reverse();
                const fresh = rows.filter(m => m.id > lastId);
                const near = this.nearBottom();
                this.messages = this.messages.map(m => rows.find(x => x.id === m.id) || m).concat(fresh);
                this.current = Object.assign({}, this.current, r.data.data.conversation);
                if (fresh.length && near) this.$nextTick(this.scrollDown);
                if (fresh.length) chatEvents.emit('read');
            }).catch(() => {});
        },
        onThreadScroll(e) {
            if (e.target.scrollTop < 60 && this.hasOlder && !this.loadingOlder && this.messages.length) {
                this.loadingOlder = true;
                this.fetchMessages(this.messages[0].id).finally(() => { this.loadingOlder = false; });
            }
        },
        nearBottom() { const el = this.$refs.scroller; return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 140; },
        keepBottom() { if (this.nearBottom()) this.scrollDown(); },
        /** Height that makes the whole page (header, title, chat, footer) exactly fit the visible screen. */
        fitHeight() {
            const shell = this.$refs.shell;
            if (!shell) return;
            const view = window.visualViewport ? window.visualViewport.height : window.innerHeight;
            const doc = document.documentElement;
            // Phones: fill the screen from the top of the chat down to the bottom menu (or the screen edge). The page
            // footer and its padding sit below, so measuring the page overflow left a short chat with empty space under it.
            if (window.innerWidth < 768) {
                const nav = document.querySelector('.bottom-nav');
                const reserve = (nav && nav.offsetHeight ? nav.offsetHeight : 0) + 12;
                const top = shell.getBoundingClientRect().top + (window.scrollY || 0);
                const fill = Math.max(320, Math.floor(view - top - reserve));
                if (Math.abs(fill - this.shellHeight) > 1) this.shellHeight = fill;
                return;
            }
            const current = shell.getBoundingClientRect().height;
            const overflow = Math.max(doc.scrollHeight, document.body.scrollHeight) - view;
            const min = window.innerWidth < 768 ? 320 : 420;
            const next = Math.max(min, Math.floor(current - overflow));
            if (Math.abs(next - this.shellHeight) > 1) {
                this.shellHeight = next;
                this.$nextTick(() => { const o = Math.max(doc.scrollHeight, document.body.scrollHeight) - view; if (o > 1 && this.shellHeight > min) this.shellHeight = Math.max(min, this.shellHeight - Math.ceil(o)); });
            }
        },
        growInput() {
            const el = this.$refs.input;
            if (!el) return;
            el.style.height = 'auto';
            el.style.height = Math.min(el.scrollHeight, 140) + 'px';
        },
        scrollDown() { const el = this.$refs.scroller; if (el) el.scrollTop = el.scrollHeight; },
        /** Files picked for one kind: checked against that kind's size and type before they are queued. */
        onPick(e, kind) {
            const files = Array.from(e.target.files || []); e.target.value = '';
            const rule = this.limits[kind] || { max_kb: kind === 'image' ? 5120 : 20480 };
            for (const f of files) {
                if (this.pending.length >= this.maxAttachments) { this.showError(this.tr('chat_too_many_attachments', 'You can send up to 10 files at a time.')); break; }
                if (f.size > rule.max_kb * 1024) {
                    this.showError((kind === 'image' ? this.tr('chat_image_too_large', 'Images can be up to 5 MB.') : this.tr('chat_attachment_too_large', 'Files can be up to 20 MB.')) + ' (' + f.name + ')');
                    continue;
                }
                const ext = (f.name.split('.').pop() || '').toLowerCase();
                if (rule.ext && kind !== 'image' && !rule.ext.includes(ext)) { this.showError(this.tr('chat_attachment_type_not_allowed', 'This file type cannot be sent.') + ' (' + f.name + ')'); continue; }
                this.pending.push({ key: Date.now() + Math.random(), kind, file: f, preview: kind === 'image' ? URL.createObjectURL(f) : '' });
            }
        },
        deleteMessage(m) {
            this.$swal.fire({
                title: this.__('are_you_sure'), text: this.tr('chat_delete_message_confirm', 'Everyone in this chat will see it as deleted.'), icon: 'warning', showCancelButton: true,
                confirmButtonText: this.__('yes_sure'), cancelButtonText: this.__('cancel'),
                confirmButtonColor: 'var(--theme-error-500)',             }).then(res => {
                if (!res.value) return;
                axios.post(this.base + '/delete_message', { conversation_id: m.conversation_id, message_id: m.id }).then(r => {
                    if (r.data.status !== 1) { this.showError(this.tr(r.data.message, r.data.message)); return; }
                    this.messages = this.messages.map(x => x.id === m.id ? Object.assign({}, x, { is_deleted: true, can_delete: false, message: null, attachment_url: null, attachment_type: null }) : x);
                    this.loadInbox(false, true);
                }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong!')));
            });
        },
        /** Reply to a message (like WhatsApp): the next message sent carries reply_to_id. */
        startReply(m) {
            this.replyingTo = m;
            this.$nextTick(() => { if (this.$refs.input) this.$refs.input.focus(); });
        },
        /** Touch screens have no hover: tapping a message shows / hides its Reply / Edit / Delete buttons. */
        toggleActions(m) { this.actionsId = this.actionsId === m.id ? null : m.id; },
        quoteName(r) { return this.isMine(r) ? this.tr('you', 'You') : r.sender_name; },
        quoteText(r) {
            if (r.is_deleted) return this.tr('chat_message_deleted', 'This message was deleted');
            if (r.message) return r.message;
            const names = { image: this.tr('image', 'Image'), video: this.tr('video', 'Video'), audio: this.tr('audio', 'Audio') };
            return names[r.attachment_type] || r.attachment_name || this.tr('file', 'File');
        },
        /** Scrolls to the quoted message and flashes it; when it is not loaded yet, older messages are fetched first. */
        jumpTo(id) {
            const go = () => {
                const el = document.getElementById('chat-msg-' + id);
                if (!el) return false;
                el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                this.flashId = id;
                setTimeout(() => { if (this.flashId === id) this.flashId = null; }, 1600);
                return true;
            };
            go();
        },
        startEdit(m) {
            if (!this.editing) this.draft = this.text;
            this.editing = m; this.text = m.message || '';
            this.$nextTick(() => { this.growInput(); if (this.$refs.input) this.$refs.input.focus(); });
        },
        /** Leaves edit mode and brings back what was being typed before it. */
        cancelEdit() {
            if (!this.editing) return;
            this.editing = null; this.text = this.draft; this.draft = '';
            this.$nextTick(this.growInput);
        },
        saveEdit() {
            const m = this.editing; const text = this.text.trim();
            if (this.sending || !text) return;
            this.sending = true;
            axios.post(this.base + '/edit_message', { conversation_id: m.conversation_id, message_id: m.id, message: text }).then(r => {
                if (r.data.status !== 1) { this.showError(this.tr(r.data.message, r.data.message)); return; }
                if (text !== m.message) this.messages = this.messages.map(x => x.id === m.id ? Object.assign({}, x, { message: text, is_edited: true }) : x);
                this.cancelEdit();
                this.loadInbox(false, true);
            }).catch(() => this.showError(this.tr('something_went_wrong', 'Something went wrong!'))).finally(() => { this.sending = false; });
        },
        removePending(i) { const p = this.pending.splice(i, 1)[0]; if (p && p.preview) URL.revokeObjectURL(p.preview); },
        clearPending() { this.pending.forEach(p => p.preview && URL.revokeObjectURL(p.preview)); this.pending = []; },
        send() {
            if (this.editing) { this.saveEdit(); return; }
            if (this.sending || (!this.text.trim() && !this.pending.length)) return;
            const fd = new FormData();
            fd.append('conversation_id', this.current.id);
            if (this.replyingTo) fd.append('reply_to_id', this.replyingTo.id);
            if (this.text.trim()) fd.append('message', this.text.trim());
            const field = { image: 'images[]', video: 'videos[]', audio: 'audios[]', file: 'files[]' };
            this.pending.forEach(p => fd.append(field[p.kind], p.file));
            this.sending = true;
            axios.post(this.base + '/send', fd).then(r => {
                if (r.data.status === 1) {
                    const sent = (r.data.data && r.data.data.messages) || [r.data.data];
                    sent.forEach(m => { if (!this.messages.some(x => x.id === m.id)) this.messages.push(m); });
                    this.text = ''; this.clearPending(); this.replyingTo = null;
                    this.$nextTick(() => { this.growInput(); this.scrollDown(); });
                    this.loadInbox(false, true);
                } else { this.showError(this.tr(r.data.message, r.data.message)); }
            }).catch(err => {
                const tooBig = err && err.response && err.response.status === 413;
                this.showError(tooBig ? this.tr('chat_attachment_too_large', 'Files can be up to 20 MB.') : this.tr('something_went_wrong', 'Something went wrong!'));
            }).finally(() => { this.sending = false; });
        },
        tagName(t) {
            const names = { refund: 'Refund', return: 'Return', delivery_delay: 'Delivery delay', damaged_item: 'Damaged item', wrong_item: 'Wrong item',
                missing_item: 'Missing item', payment_issue: 'Payment issue', order_status: 'Order status', cancellation: 'Cancellation',
                product_question: 'Product question', coupon: 'Coupon', account: 'Account', other: 'Other' };
            return this.tr('chat_tag_' + t, names[t] || t);
        },
        runAi(mode) {
            this.ai.busy = mode;
            axios.post(this.base + '/ai', { conversation_id: this.current.id, mode, text: mode === 'improve' ? this.text : undefined, lang: this.panelLang(), tone: mode === 'summary' ? undefined : this.ai.tone }).then(r => {
                if (r.data.status !== 1) { this.showError(this.tr(r.data.message, r.data.message)); return; }
                if (mode === 'summary') this.ai.summary = r.data.data.text; else { this.text = r.data.data.text; this.$nextTick(this.growInput); }
            }).catch(() => this.showError(this.tr('ai_request_failed', 'The AI could not answer. Try again.'))).finally(() => { this.ai.busy = ''; });
        },
    },
};
</script>

<style scoped>
/* ---------- page head ---------- */
.chat-head-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; margin-bottom: 14px; }
.chat-page-title { margin: 0; color: var(--ui-heading); font-size: 1.35rem; font-weight: 600; }
.chat-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-inline-start: auto; }
.chat-actions .btn { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; }
.chat-filter { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text); border-radius: 999px; padding: 4px 6px 4px 12px; font-size: 0.85rem; }
.chat-filter button { border: 0; background: transparent; color: var(--ui-text-muted); display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; }
.chat-filter button:hover { background: var(--ui-surface); color: var(--ui-heading); }

/* ---------- shell: list + thread ---------- */
.chat-shell { display: grid; grid-template-columns: minmax(300px, 380px) minmax(0, 1fr); gap: 16px; height: calc(100dvh - 220px); min-height: 320px; }
.chat-list, .chat-thread { display: flex; flex-direction: column; min-height: 0; min-width: 0; background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: var(--ui-radius, 12px); overflow: hidden; }

/* ---------- list ---------- */
.chat-search { position: relative; padding: 12px 12px 8px; flex: none; }
.chat-search-box { position: relative; }
.chat-search-icon { position: absolute; inset-inline-start: 12px; top: 50%; transform: translateY(-50%); z-index: 2; color: var(--ui-text-muted); pointer-events: none; }
/* Global input rules reset the padding; keep room for the icon so it never sits on the text */
.chat-search-box input.form-control.chat-search-input { padding-inline-start: 38px !important; padding-inline-end: 12px; border-radius: 10px; }
.chat-tabs-wrap { flex: none; display: flex; align-items: center; gap: 4px; padding: 0 6px 10px; border-bottom: 1px solid var(--ui-border); }
.chat-tab-nav { flex: none; width: 28px; height: 28px; display: grid; place-items: center; border: 0; border-radius: 8px; background: transparent; color: var(--ui-text-muted); }
.chat-tab-nav:hover { background: var(--ui-surface-muted); color: var(--ui-heading); }
.chat-tabs { flex: 1; min-width: 0; display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; scroll-behavior: smooth; }
.chat-tabs::-webkit-scrollbar { display: none; }
.chat-tabs button { flex: none; display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text); border-radius: 999px; padding: 5px 12px; font-size: 0.8rem; white-space: nowrap; }
.chat-tabs button:hover { border-color: var(--ui-border-strong); }
.chat-tabs button.on { background: var(--ui-primary-soft); border-color: var(--theme-primary-500); color: var(--ui-heading); font-weight: 600; }
.chat-list-scroll { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; }
.chat-list-empty { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 40px 16px; color: var(--ui-text-muted); text-align: center; }
.conv-item { display: flex; align-items: flex-start; gap: 12px; width: 100%; padding: 12px 14px; border: 0; border-bottom: 1px solid var(--ui-border); background: transparent; color: var(--ui-text); text-align: start; position: relative; }
.conv-item:hover { background: var(--ui-surface-muted); }
.conv-item.active { background: var(--ui-primary-soft); }
.conv-item.active::before { content: ''; position: absolute; inset-inline-start: 0; top: 0; bottom: 0; width: 3px; background: var(--theme-primary-500); }
.conv-item:focus-visible, .chat-tabs button:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: -2px; }
.conv-avatar { flex: none; width: 42px; height: 42px; border-radius: 50%; display: grid; place-items: center; overflow: hidden; background: var(--ui-surface-muted); border: 1px solid var(--ui-border); color: var(--ui-text-muted); font-weight: 700; font-size: 0.85rem; }
.conv-avatar.is-lg { width: 48px; height: 48px; font-size: 0.95rem; }
.conv-avatar img { width: 100%; height: 100%; object-fit: cover; }
.conv-main { flex: 1; min-width: 0; display: grid; gap: 3px; }
.conv-top, .conv-mid { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-width: 0; }
.conv-title { color: var(--ui-heading); font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-flex; align-items: center; min-width: 0; }
.conv-swap { margin: 0 6px; flex: none; color: var(--ui-text-muted); }
.conv-time { flex: none; color: var(--ui-text-muted); font-size: 0.75rem; }
.conv-tags { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 3px; }
.conv-tag { display: inline-block; padding: 0 7px; border-radius: 999px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 11px; line-height: 1.6; }
.chat-tone { flex: none; width: 118px; align-self: center; }
.conv-last { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--ui-text-muted); font-size: 0.85rem; }
.conv-unread { flex: none; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; background: var(--theme-primary-500); color: #fff; font-size: 0.72rem; font-weight: 700; display: grid; place-items: center; }
.conv-type { color: var(--ui-text-muted); font-size: 0.75rem; display: inline-flex; align-items: center; gap: 3px; flex-wrap: wrap; }
.conv-more { padding: 12px; text-align: center; }
.skel { display: block; background: linear-gradient(90deg, var(--ui-surface-muted) 25%, var(--ui-border) 50%, var(--ui-surface-muted) 75%); background-size: 200% 100%; animation: chat-skel 1.2s infinite linear; border-radius: 6px; }
.skel-line { height: 10px; margin-bottom: 8px; }
.conv-avatar.skel { border: 0; }
@keyframes chat-skel { to { background-position: -200% 0; } }
@keyframes summary-up { from { transform: translateY(100%); } to { transform: translateY(0); } }
@media (prefers-reduced-motion: reduce) { .skel { animation: none; } .thread-summary { animation: none !important; } }

/* ---------- thread ---------- */
.thread-header { flex: none; display: flex; align-items: center; gap: 12px; padding: 12px 18px; border-bottom: 1px solid var(--ui-border); }
.thread-back { display: none; flex: none; width: 36px; height: 36px; place-items: center; border: 1px solid var(--ui-border); border-radius: 10px; background: var(--ui-surface-muted); color: var(--ui-text); }
.thread-title-wrap { flex: 1; min-width: 0; display: grid; gap: 3px; }
.thread-title { color: var(--ui-heading); font-weight: 600; font-size: 1.05rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: flex; align-items: center; }
.thread-meta { display: flex; flex-wrap: wrap; align-items: center; column-gap: 14px; row-gap: 2px; color: var(--ui-text-muted); font-size: 0.82rem; min-width: 0; }
.thread-meta > * { display: inline-flex; align-items: center; gap: 5px; white-space: nowrap; }
.chat-link { color: var(--ui-text-muted); text-decoration: none; }
.chat-link:hover { color: var(--theme-primary-600); text-decoration: underline; }
.thread-ai-btn { flex: none; display: inline-flex; align-items: center; gap: 8px; white-space: nowrap; border-radius: 10px; padding: 7px 14px; }
.thread-summary { flex: none; max-height: 40%; overflow-y: auto; margin: 10px 16px 0; padding: 10px 12px; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 8px); background: var(--ui-surface-muted); color: var(--ui-text); font-size: 0.875rem; }
.thread-summary-backdrop { display: none; }
.thread-summary-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.thread-summary-head b { display: inline-flex; align-items: center; gap: 6px; color: var(--ui-heading); }
.thread-summary-head button { border: 0; background: transparent; color: var(--ui-text-muted); display: grid; place-items: center; }
.thread-summary p { margin: 6px 0 0; white-space: pre-line; }
.thread-body { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 12px 18px 16px; background: var(--ui-bg); display: flex; flex-direction: column; gap: 6px; }
.date-sep { display: flex; justify-content: center; margin: 10px 0 4px; }
.date-sep span { font-size: 0.72rem; font-weight: 600; color: var(--ui-text-muted); background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 999px; padding: 2px 12px; }
.thread-no-msgs { margin: auto; color: var(--ui-text-muted); font-size: 0.9rem; }
.msg-row { display: flex; }
.msg-row.mine { justify-content: flex-end; }
.msg-actions { flex: none; align-self: center; order: -1; display: flex; gap: 4px; margin-inline-end: 6px; opacity: 0; }
.msg-row:hover .msg-actions, .msg-actions:focus-within { opacity: 1; }
.msg-action { width: 28px; height: 28px; display: grid; place-items: center; padding: 0; border: 1px solid var(--ui-border); border-radius: 8px; background: var(--ui-surface); color: var(--ui-text-muted); cursor: pointer; }
.msg-action:hover { color: var(--ui-heading); border-color: var(--ui-border-strong); }
.msg-action.is-danger:hover { color: var(--theme-error-600); border-color: var(--theme-error-600); }
:global(body.theme-dark .msg-action.is-danger:hover) { color: var(--theme-error-400); border-color: var(--theme-error-400); }
/* Touch and phones: no hover, so a tap on a message shows its buttons in a row under that message (nothing overlaps, no width is taken beside the bubble). */
@media (hover: none), (max-width: 767px) {
    .msg-row { flex-wrap: wrap; }
    .msg-actions { display: none; order: 2; flex: 0 0 100%; justify-content: flex-start; gap: 8px; margin: 4px 0 2px; opacity: 1; }
    .msg-row.mine .msg-actions { justify-content: flex-end; }
    .msg-row.show-actions .msg-actions { display: flex; }
    .msg-action { width: 38px; height: 38px; border-radius: 10px; }
}
.msg-row.is-flash .msg-bubble, .msg-row.is-flash .media-bubble { animation: msg-flash 1.6s ease; }
@keyframes msg-flash { 0%, 60% { box-shadow: 0 0 0 3px var(--theme-primary-500); } 100% { box-shadow: 0 0 0 0 transparent; } }
.reply-bar { border-inline-start: 3px solid var(--theme-primary-500); }
.reply-quote { display: grid; gap: 1px; width: 100%; min-width: min(160px, 100%); max-width: 100%; margin: 0 0 4px; padding: 5px 8px; text-align: start; border: 0; border-inline-start: 3px solid var(--theme-primary-500); border-radius: 8px; background: var(--ui-surface-muted); color: var(--ui-text); cursor: pointer; }
.reply-quote b { font-size: 0.72rem; font-weight: 600; color: var(--theme-primary-600); }
.reply-quote span { font-size: 0.8rem; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; word-break: break-word; }
.reply-quote.is-outside { width: auto; }
.msg-row.mine .msg-bubble .reply-quote { background: rgba(255, 255, 255, 0.18); border-inline-start-color: #fff; color: #fff; }
.msg-row.mine .msg-bubble .reply-quote b { color: #fff; }
:global(body.theme-dark .reply-quote b) { color: var(--theme-primary-400); }
.edit-bar { flex: none; display: flex; align-items: center; gap: 10px; padding: 8px 18px; border-top: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text); }
.edit-bar span { flex: 1; min-width: 0; display: grid; font-size: 0.8rem; }
.edit-bar small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--ui-text-muted); }
.edit-bar button { flex: none; display: grid; place-items: center; width: 26px; height: 26px; padding: 0; border: 0; border-radius: 8px; background: transparent; color: var(--ui-text-muted); cursor: pointer; }
.edit-bar + .thread-input { border-top: 0; }
.msg-col { display: grid; gap: 3px; max-width: min(78%, 560px); min-width: 0; }
.msg-row.mine .msg-col { justify-items: end; }
.msg-sender { color: var(--ui-text-muted); font-size: 0.75rem; font-weight: 600; padding: 0 4px; }
.msg-role { font-weight: 400; margin-inline-start: 4px; }
.msg-bubble { position: relative; padding: 8px 12px 6px; border-radius: 14px; border-end-start-radius: 4px; background: var(--ui-surface); border: 1px solid var(--ui-border); color: var(--ui-text); display: grid; gap: 2px; min-width: 0; }
.msg-row.mine .msg-bubble { border-end-start-radius: 14px; border-end-end-radius: 4px; background: var(--theme-primary-500); border-color: var(--theme-primary-500); color: #fff; }
.msg-text { white-space: pre-wrap; overflow-wrap: anywhere; line-height: 1.45; }
.msg-time { justify-self: end; display: inline-flex; align-items: center; gap: 3px; font-size: 0.7rem; color: var(--ui-text-muted); }
.msg-row.mine .msg-time { color: rgba(255, 255, 255, 0.85); }
.msg-row .msg-bubble.is-deleted { background: var(--ui-surface); border-color: var(--ui-border); color: var(--ui-text-muted); font-style: italic; }
.msg-bubble.is-deleted .msg-text { display: inline-flex; align-items: center; gap: 6px; }
.msg-row .msg-bubble.is-deleted .msg-time { color: var(--ui-text-muted); }
.media-bubble { position: relative; border-radius: 14px; overflow: hidden; border: 1px solid var(--ui-border); background: var(--ui-surface); line-height: 0; }
.msg-img { display: block; max-width: min(280px, 60vw); max-height: 300px; object-fit: cover; }
.msg-video { display: block; width: min(320px, 70vw); max-height: 300px; background: #000; }
.media-time { position: absolute; inset-inline-end: 8px; bottom: 8px; display: inline-flex; align-items: center; gap: 3px; line-height: 1; font-size: 0.7rem; color: #fff; background: rgba(0, 0, 0, 0.55); padding: 3px 7px; border-radius: 999px; pointer-events: none; }
.msg-video + .media-time { bottom: auto; top: 8px; }
.audio-bubble { padding: 8px; }
.msg-audio { display: block; width: min(280px, 64vw); height: 40px; }
.file-card { display: flex; align-items: center; gap: 10px; min-width: 0; max-width: 320px; text-decoration: none; color: inherit; }
.file-icon { flex: none; width: 40px; height: 40px; border-radius: 10px; display: grid; place-items: center; background: var(--ui-primary-soft); color: var(--theme-primary-600); }
.msg-row.mine .file-icon { background: rgba(255, 255, 255, 0.2); color: #fff; }
.file-meta { flex: 1; min-width: 0; display: grid; }
.file-meta b { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600; }
.file-meta small { opacity: 0.8; font-size: 0.75rem; }
.file-dl { flex: none; opacity: 0.8; }
.file-card:hover .file-dl { opacity: 1; }
.thread-readonly { flex: none; display: flex; align-items: center; justify-content: center; gap: 8px; padding: 14px 16px; border-top: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text-muted); font-size: 0.875rem; text-align: center; }

/* ---------- composer ---------- */
.pending-strip { flex: none; display: flex; gap: 8px; padding: 10px 18px 0; overflow-x: auto; border-top: 1px solid var(--ui-border); }
.pending-item { position: relative; flex: none; display: inline-flex; align-items: center; gap: 6px; height: 56px; border: 1px solid var(--ui-border); border-radius: 10px; background: var(--ui-surface-muted); color: var(--ui-text); padding: 0 28px 0 10px; font-size: 0.8rem; max-width: 200px; }
.pending-item.is-image { width: 56px; padding: 0; overflow: hidden; }
.pending-item img { width: 100%; height: 100%; object-fit: cover; }
.pending-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pending-remove { position: absolute; top: 3px; inset-inline-end: 3px; width: 20px; height: 20px; border-radius: 50%; border: 0; display: grid; place-items: center; background: rgba(0, 0, 0, 0.6); color: #fff; }
.thread-input { flex: none; display: flex; align-items: flex-end; gap: 6px; padding: 12px 18px; border-top: 1px solid var(--ui-border); background: var(--ui-surface); }
.pending-strip + .thread-input { border-top: 0; }
.chat-tool { flex: none; width: 40px; height: 40px; display: grid; place-items: center; border: 0; border-radius: 10px; background: transparent; color: var(--ui-text-muted); cursor: pointer; }
.chat-tool:hover:not(:disabled) { background: var(--ui-surface-muted); color: var(--ui-heading); }
.chat-tool:disabled { opacity: 0.5; cursor: default; }
.chat-tool:focus-visible, .chat-send:focus-visible { outline: 2px solid var(--theme-primary-500); outline-offset: 2px; }
.chat-input { flex: 1; min-width: 0; }
.chat-input textarea { display: block; width: 100%; resize: none; min-height: 44px; max-height: 140px; line-height: 1.45; border: 1px solid var(--ui-border-strong); border-radius: 22px; padding: 10px 18px; background: var(--ui-surface); color: var(--ui-text); }
.chat-input textarea::placeholder { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.chat-input textarea:focus { outline: none; border-color: var(--theme-primary-500); box-shadow: 0 0 0 3px var(--ui-primary-soft); }
.chat-send { flex: none; width: 44px; height: 44px; display: grid; place-items: center; border: 0; border-radius: 50%; background: var(--theme-primary-500); color: #fff; }
.chat-send:hover:not(:disabled) { background: var(--theme-primary-600); }
.chat-send:disabled { opacity: 0.55; }
.attach-menu-wrap { position: relative; flex: none; }
.attach-menu { position: absolute; bottom: calc(100% + 8px); inset-inline-start: 0; z-index: 20; min-width: 180px; padding: 6px; border: 1px solid var(--ui-border); border-radius: 12px; background: var(--ui-surface); box-shadow: 0 10px 30px rgba(0, 0, 0, 0.18); display: grid; }
.attach-menu button { display: flex; align-items: center; gap: 10px; border: 0; background: transparent; color: var(--ui-text); padding: 9px 10px; border-radius: 8px; text-align: start; }
.attach-menu button:hover { background: var(--ui-surface-muted); color: var(--ui-heading); }
.attach-tones { display: flex; flex-wrap: wrap; gap: 6px; width: 220px; padding: 8px 4px 2px; }
.attach-tones:not(:first-child) { margin-top: 4px; border-top: 1px solid var(--ui-border); }
.attach-tones-label { width: 100%; font-size: 0.75rem; font-weight: 600; color: var(--ui-text-muted); }
.attach-menu .attach-tones .tone-chip { border: 1px solid var(--ui-border); border-radius: 999px; padding: 4px 12px; font-size: 0.82rem; }
.attach-menu .attach-tones .tone-chip.on { background: var(--ui-primary-soft); border-color: var(--theme-primary-500); color: var(--ui-heading); font-weight: 600; }

/* ---------- empty thread ---------- */
.thread-empty { margin: auto; padding: 24px; text-align: center; color: var(--ui-text-muted); max-width: 360px; }
.thread-empty-art { width: 84px; height: 84px; border-radius: 50%; display: inline-grid; place-items: center; background: var(--ui-primary-soft); color: var(--theme-primary-600); margin-bottom: 14px; }
.thread-empty h5 { color: var(--ui-heading); margin-bottom: 6px; }
.thread-empty p { margin: 0; font-size: 0.9rem; }

/* ---------- picker ---------- */
.picker-tabs { display: flex; gap: 6px; margin-bottom: 10px; flex-wrap: wrap; }
.picker-tabs button { border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text); border-radius: 999px; padding: 4px 12px; font-size: 0.85rem; }
.picker-tabs button.on { background: var(--ui-primary-soft); border-color: var(--theme-primary-500); color: var(--ui-heading); font-weight: 600; }
.picker-list { max-height: min(380px, 60vh); overflow-y: auto; border: 1px solid var(--ui-border); border-radius: var(--ui-radius-sm, 8px); }

[dir=rtl] .flip { transform: scaleX(-1); }

/* ---------- responsive ---------- */
@media (min-width: 1400px) { .chat-shell { grid-template-columns: 400px minmax(0, 1fr); } }
@media (max-width: 1199px) { .chat-shell { grid-template-columns: minmax(270px, 320px) minmax(0, 1fr); gap: 12px; } }
@media (max-width: 991px) {
    .chat-shell { grid-template-columns: 260px minmax(0, 1fr); }
    .conv-item { padding: 10px 12px; gap: 10px; }
    .conv-avatar { width: 38px; height: 38px; }
    .chat-btn-label { display: none; }
    .msg-col { max-width: 85%; }
    .thread-header, .thread-input { padding-inline: 12px; }
    .thread-body { padding-inline: 12px; }
}
/* Mobile: one pane at a time (list, or the open chat with a back button) */
@media (max-width: 767px) {
    /* AI summary on a phone: a bottom sheet over the chat (like the customer app), the whole text scrolls inside it */
    .thread-summary-backdrop { display: block; position: fixed; inset: 0; z-index: 1049; background: rgba(0, 0, 0, 0.45); }
    .thread-summary { position: fixed; inset-inline: 0; bottom: 0; z-index: 1050; max-height: 70dvh; margin: 0; padding: 18px 16px calc(16px + env(safe-area-inset-bottom, 0px));
        border: 0; border-top: 1px solid var(--ui-border); border-radius: 20px 20px 0 0; background: var(--ui-surface); font-size: 0.95rem; line-height: 1.5;
        box-shadow: 0 -10px 30px rgba(0, 0, 0, 0.25); animation: summary-up 0.25s ease-out; }
    .thread-summary::before { content: ''; display: block; width: 40px; height: 4px; margin: -8px auto 12px; border-radius: 2px; background: var(--ui-border-strong, var(--ui-border)); }
    .thread-summary-head b { font-size: 1rem; }
    .thread-summary-head button { width: 32px; height: 32px; }
    .thread-summary p { margin-top: 10px; }
    .chat-head-bar { margin-bottom: 10px; }
    .chat-actions { width: 100%; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; margin-inline-start: 0; }
    .chat-actions::-webkit-scrollbar { display: none; }
    .chat-actions .btn { padding: 6px 12px; font-size: 0.85rem; }
    .chat-shell { grid-template-columns: minmax(0, 1fr); gap: 0; }
    .chat-shell .chat-thread { display: none; }
    .chat-shell.show-thread .chat-list { display: none; }
    .chat-shell.show-thread .chat-thread { display: flex; }
    .thread-back { display: grid; }
    .thread-header { padding: 8px 10px; gap: 8px; }
    .conv-avatar.is-lg { width: 40px; height: 40px; }
    .thread-title { font-size: 0.95rem; }
    .thread-meta { font-size: 0.75rem; column-gap: 10px; }
    .thread-ai-btn { padding: 6px 10px; }
    .thread-body { padding: 10px; }
    .msg-col { max-width: 88%; }
    .thread-input { padding: 8px; gap: 4px; }
    .chat-tool { width: 36px; height: 36px; }
    .chat-send { width: 42px; height: 42px; }
    .chat-input textarea { font-size: 16px; min-height: 42px; padding: 9px 14px; border-radius: 21px; } /* no zoom on iOS */
    .pending-strip { padding: 8px 8px 0; }
    .edit-bar { padding: 8px 12px; }
    .msg-text { overflow-wrap: anywhere; }
}
@media (max-width: 400px) {
    .thread-input { padding: 6px; gap: 2px; }
    .chat-tool { width: 32px; height: 32px; }
    .chat-send { width: 40px; height: 40px; }
    .chat-input textarea { padding: 8px 12px; font-size: 15px; }
    .msg-col { max-width: 92%; }
    .chat-actions .btn span { display: none; }
    .chat-actions .btn { width: 40px; justify-content: center; padding: 6px 0; }
}
</style>
