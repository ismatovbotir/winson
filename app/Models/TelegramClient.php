<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person talking to the AI assistant, in one of CHANNELS: the Telegram bot
 * (registered = went through language → phone → name → surname) or the site
 * chat widget (anonymous visitor identified by `site_token` from an encrypted
 * cookie; name/phone only if they leave them). Same table, typed by `channel`.
 */
class TelegramClient extends Model
{
    public const CHANNELS = ['telegram', 'site'];

    protected $fillable = [
        'channel', 'site_token', 'telegram_user_id', 'chat_id', 'first_name', 'last_name', 'username', 'name', 'surname', 'registration_step',
        'language_code', 'lang', 'phone', 'registered_at', 'last_seen_at', 'is_blocked',
    ];

    protected $casts = [
        'registered_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'is_blocked' => 'boolean',
    ];

    public function messages(): HasMany
    {
        return $this->hasMany(TelegramMessage::class)->orderBy('id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(TelegramConversation::class)->orderByDesc('id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** Letters (any script), spaces, apostrophes, hyphens; 2–50 chars. */
    public static function validName(string $value): bool
    {
        return (bool) preg_match("/^[\\p{L}][\\p{L}\\p{M} '\\x{2019}\\x{02BB}\\x{02BC}-]{1,49}$/u", trim($value));
    }

    public function isSite(): bool
    {
        return $this->channel === 'site';
    }

    public function isRegistered(): bool
    {
        return $this->registered_at !== null;
    }

    /** Registered name (typed by the client) first, then the Telegram profile name; site visitors → "Site visitor #id". */
    public function displayName(): string
    {
        $fallback = $this->isSite()
            ? __('admin.tg_clients.site_visitor', ['id' => $this->id])
            : ($this->username ? '@'.$this->username : '#'.$this->telegram_user_id);

        return trim($this->name.' '.$this->surname) ?: trim($this->first_name.' '.$this->last_name) ?: $fallback;
    }

    /** Create/update from a Telegram "from" user object. */
    public static function fromTelegram(array $from, int $chatId): self
    {
        $client = static::firstOrNew(['telegram_user_id' => $from['id']]);
        $client->fill([
            'chat_id' => $chatId,
            'first_name' => $from['first_name'] ?? null,
            'last_name' => $from['last_name'] ?? null,
            'username' => $from['username'] ?? null,
            'language_code' => $from['language_code'] ?? $client->language_code,
            'last_seen_at' => now(),
        ])->save();

        return $client;
    }
}
