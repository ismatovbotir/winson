<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A chat (person or managers' group) that receives the bot's admin
 * notifications for the events it subscribed to. See Telegram::notify().
 */
class TelegramRecipient extends Model
{
    /** site_order: quote cart from the website · bot_lead: bot or site-chat client asked for a price/manager ·
     *  hot_conversation: ended conversation with high interest · new_client: bot registration done. */
    public const EVENTS = ['site_order', 'bot_lead', 'hot_conversation', 'new_client'];

    public const ROLES = ['main', 'orders', 'other'];

    /** Events pre-selected for a role (and used when none are ticked). */
    public const ROLE_EVENTS = [
        'main' => self::EVENTS,
        'orders' => ['site_order', 'bot_lead'],
        'other' => [],
    ];

    protected $fillable = ['name', 'chat_id', 'role', 'events', 'is_active'];

    protected function casts(): array
    {
        return ['events' => 'array', 'is_active' => 'boolean'];
    }

    /** Active recipients subscribed to $event. */
    public static function for(string $event): Collection
    {
        return static::query()->where('is_active', true)->orderBy('id')->get()
            ->filter(fn (self $r) => in_array($event, $r->events ?? [], true))
            ->values();
    }

    public function wants(string $event): bool
    {
        return in_array($event, $this->events ?? [], true);
    }
}
