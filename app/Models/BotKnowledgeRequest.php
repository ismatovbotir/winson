<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A client asked the bot for a setting that had no published guide (see App\Support\KnowledgeRequests). */
class BotKnowledgeRequest extends Model
{
    public const STATUSES = ['open', 'sent', 'dismissed'];

    protected $fillable = [
        'bot_knowledge_id', 'telegram_client_id', 'telegram_conversation_id', 'product_id',
        'model', 'question', 'language', 'status', 'sent_at',
    ];

    protected $casts = ['sent_at' => 'datetime'];

    public function knowledge(): BelongsTo
    {
        return $this->belongsTo(BotKnowledge::class, 'bot_knowledge_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(TelegramClient::class, 'telegram_client_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Guides are stored in uz (Latin) and ru: Russian readers get ru, everyone else uz. */
    public function guideLocale(): string
    {
        return $this->language === 'ru' ? 'ru' : 'uz';
    }
}
