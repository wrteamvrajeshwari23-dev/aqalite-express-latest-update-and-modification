<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatMessage extends Model
{
    protected $table = 'chat_messages';
    protected $guarded = ['id'];
    // deleted_at is not Laravel's SoftDeletes: a deleted message stays in the thread (shown as deleted) with its text and file.
    protected $casts = ['read_at' => 'datetime', 'deleted_at' => 'datetime', 'edited_at' => 'datetime'];

    public function conversation()
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }
}
