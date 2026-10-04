<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['telegram_client_id', 'telegram_conversation_id', 'role', 'type', 'text'];

    /** Types shown in the admin log (incoming + outgoing). */
    public const TYPES = ['text', 'command', 'contact', 'photo', 'voice', 'video', 'document', 'sticker', 'location', 'button', 'guide', 'other'];

    /** [type, content] for an incoming Telegram message. */
    public static function describe(array $message): array
    {
        $text = trim((string) ($message['text'] ?? ''));
        $caption = trim((string) ($message['caption'] ?? ''));

        return match (true) {
            isset($message['contact']) => ['contact', '+'.ltrim((string) ($message['contact']['phone_number'] ?? ''), '+')],
            $text !== '' && $text[0] === '/' => ['command', $text],
            $text !== '' => ['text', $text],
            isset($message['photo']) => ['photo', $caption ?: '[photo]'],
            isset($message['voice']) || isset($message['audio']) => ['voice', $caption ?: '[voice]'],
            isset($message['video']) || isset($message['video_note']) => ['video', $caption ?: '[video]'],
            isset($message['document']) => ['document', ($message['document']['file_name'] ?? '[file]').($caption ? ' — '.$caption : '')],
            isset($message['sticker']) => ['sticker', ($message['sticker']['emoji'] ?? '').' [sticker]'],
            isset($message['location']) => ['location', ($message['location']['latitude'] ?? '?').', '.($message['location']['longitude'] ?? '?')],
            default => ['other', '[unsupported message]'],
        };
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(TelegramClient::class, 'telegram_client_id');
    }
}
