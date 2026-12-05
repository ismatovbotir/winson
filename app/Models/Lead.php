<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A "request a price" submission (see App\Support\Telegram::notifyLead). */
class Lead extends Model
{
    public const STATUSES = ['new', 'in_progress', 'done'];

    /** site = quote cart, chat = site chat (AI), bot = Telegram bot, telegram = Mini App. */
    public const SOURCES = ['site', 'chat', 'bot', 'telegram'];

    protected $fillable = ['source', 'product_id', 'items', 'telegram_client_id', 'name', 'phone', 'message', 'telegram_user_id', 'telegram_username', 'locale', 'status'];

    protected function casts(): array
    {
        return ['items' => 'array'];
    }

    /** Cart line name in the current language. */
    public static function itemName(array $item): string
    {
        return (string) (app()->getLocale() === 'ru' ? ($item['name_ru'] ?? $item['name_uz'] ?? '') : ($item['name_uz'] ?? $item['name_ru'] ?? ''));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(TelegramClient::class, 'telegram_client_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
