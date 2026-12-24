<?php

namespace App\Console\Commands;

use App\Models\ChatConversation;
use App\Services\Ai\AiException;
use App\Services\Ai\AiSettings;
use App\Services\ChatAiService;
use Illuminate\Console\Command;

/**
 * chat:ai-tag: tags conversations whose customer wrote since the last tagging (refund, delivery delay, payment issue, ...),
 * for the chat list chips and Chat > Top complaints. Runs only when AI and "AI in chat" are on; a few per run.
 */
class TagChatsWithAi extends Command
{
    protected $signature = 'chat:ai-tag {--limit=15 : conversations per run}';
    protected $description = 'Tag recent customer chats by topic with AI (Top complaints report)';

    public function handle(ChatAiService $ai): int
    {
        if (!AiSettings::enabled() || !ChatAiService::available()) {
            $this->info('AI or chat AI is off; nothing to do.');
            return self::SUCCESS;
        }
        $rows = ChatConversation::withoutGlobalScopes()
            ->where('last_message_at', '>=', now()->subDays(30))
            ->whereExists(fn ($q) => $q->from('chat_messages')->whereColumn('chat_messages.conversation_id', 'chat_conversations.id')
                ->where('chat_messages.sender_type', 'customer')->whereNotNull('chat_messages.message'))
            ->where(fn ($q) => $q->whereNull('ai_tagged_at')->orWhereColumn('last_message_at', '>', 'ai_tagged_at'))
            ->orderByDesc('last_message_at')->limit(max(1, min(50, (int) $this->option('limit'))))->get();
        $done = 0;
        foreach ($rows as $c) {
            try {
                $ai->tag($c);
                $done++;
            } catch (AiException $e) {
                $this->warn("#{$c->id}: " . $e->getMessage());
                if (in_array($e->getMessage(), ['ai_api_key_not_configured', 'ai_is_disabled'], true)) {
                    break;
                }
            } catch (\Throwable $e) {
                $this->warn("#{$c->id}: " . $e->getMessage());
            }
        }
        $this->info("Tagged {$done} of {$rows->count()} chats.");
        return self::SUCCESS;
    }
}
