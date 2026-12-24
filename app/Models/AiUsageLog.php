<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One AI call (App\Services\Ai\AiManager): feature, provider, model, tokens, time, success. Settings > AI Settings shows the last 30 days. */
class AiUsageLog extends Model
{
    protected $table = 'ai_usage_logs';

    protected $fillable = ['feature', 'provider', 'model', 'user_id', 'seller_id', 'input_tokens', 'output_tokens', 'duration_ms', 'ok', 'error'];

    protected $casts = ['ok' => 'boolean'];
}
