<?php

namespace App\Services\Ai;

/**
 * Kept for callers written before the AI provider choice (chat AI): it now uses whichever provider is active in
 * Settings > AI Settings (Gemini, OpenAI, Claude, Groq, ...), through AiManager.
 */
class GeminiClient
{
    /** AI is switched on and the active provider has its key and model. */
    public static function configured(): bool
    {
        return AiSettings::enabled();
    }

    /** Returns the generated text, or throws \RuntimeException (AiException) with a translation key or the provider's message. */
    public static function text(string $prompt, int $timeout = 30, string $feature = 'chat'): string
    {
        return trim(app(AiManager::class)->text($prompt, $feature, ['timeout' => $timeout]));
    }
}
