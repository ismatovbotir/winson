<?php

namespace App\Support;

use App\Models\BotKnowledge;
use App\Models\Lead;
use App\Models\Product;
use App\Models\TelegramClient;
use App\Models\TelegramConversation;
use App\Models\TelegramRecipient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Telegram Bot API + Mini App helpers. Token etc. come from .env via
 * config('services.telegram'); everything degrades gracefully (no exceptions
 * to visitors) when the bot isn't configured yet.
 */
class Telegram
{
    /** initData older than this is rejected (replay protection). */
    public const INIT_DATA_TTL = 86400;

    public static function token(): ?string
    {
        return config('services.telegram.bot_token') ?: null;
    }

    public static function configured(): bool
    {
        return (bool) self::token();
    }

    /** Record a bot message in the client's log (only for private chats of known clients). */
    public static function logOutgoing(int|string|null $chatId, string $type, string $text): void
    {
        if (! $chatId || (int) $chatId <= 0) {
            return; // groups (managers' chat) aren't client conversations
        }
        try {
            $client = TelegramClient::where('chat_id', $chatId)->first();
            $client?->messages()->create(['role' => 'bot', 'type' => $type, 'text' => Str::limit($text, 4000)]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Give one chat (a registered client) the "Katalog" Mini App menu button. */
    public static function setCatalogMenuButton(int|string $chatId, string $locale): void
    {
        self::api('setChatMenuButton', [
            'chat_id' => $chatId,
            'menu_button' => [
                'type' => 'web_app',
                'text' => $locale === 'ru' ? 'Каталог' : 'Katalog',
                'web_app' => ['url' => route('tg.home', ['locale' => $locale])],
            ],
        ]);
    }

    /**
     * Public t.me link to the bot (null if TELEGRAM_BOT_USERNAME is empty).
     * $start becomes the /start payload (Telegram allows ≤64 of A-Za-z0-9_-),
     * e.g. "site" or "p-wni-9610" — lets the bot know where the client came from.
     */
    public static function botUrl(?string $start = null): ?string
    {
        $username = ltrim((string) config('services.telegram.bot_username'), '@');
        if ($username === '' || ! preg_match('/^[A-Za-z0-9_]{4,64}$/', $username)) {
            return null;
        }
        $start = $start !== null ? substr(preg_replace('/[^A-Za-z0-9_-]/', '', $start), 0, 64) : '';

        return "https://t.me/{$username}".($start !== '' ? "?start={$start}" : '');
    }

    /** Secret Telegram must echo in X-Telegram-Bot-Api-Secret-Token (1–256 chars of A-Za-z0-9_-). */
    public static function webhookSecret(): ?string
    {
        $secret = config('services.telegram.webhook_secret');
        if ($secret) {
            return $secret;
        }

        // Not set in .env: derive a stable one from the token (still unguessable).
        return self::token() ? substr(hash('sha256', 'winson-webhook|'.self::token()), 0, 48) : null;
    }

    /**
     * Call a Bot API method; returns the decoded response or null on failure (logged).
     * Successful sendMessage calls to a client's chat are written to that client's
     * message log (role "bot") unless $log = false (e.g. AI answers, stored separately).
     */
    public static function api(string $method, array $params = [], bool $log = true): ?array
    {
        if (! self::configured()) {
            return null;
        }

        try {
            $response = Http::timeout(10)->asJson()->post('https://api.telegram.org/bot'.self::token().'/'.$method, $params);
            $json = $response->json();
            if (! ($json['ok'] ?? false)) {
                Log::warning("Telegram {$method} failed", ['status' => $response->status(), 'description' => $json['description'] ?? null]);
            } elseif ($log && $method === 'sendMessage' && isset($params['text'])) {
                self::logOutgoing($params['chat_id'] ?? null, 'text', (string) $params['text']);
            }

            return $json;
        } catch (Throwable $e) {
            Log::warning("Telegram {$method} error: ".$e->getMessage());

            return null;
        }
    }

    /**
     * Validate Mini App initData (https://core.telegram.org/bots/webapps#validating-data-received-via-the-mini-app):
     * secret = HMAC_SHA256("WebAppData", bot_token); hash = HMAC_SHA256(data_check_string, secret).
     * Returns the Telegram user array, or null if missing/forged/expired.
     */
    public static function validateInitData(?string $initData): ?array
    {
        if (! $initData || ! self::configured()) {
            return null;
        }

        parse_str($initData, $fields);
        $hash = $fields['hash'] ?? null;
        if (! is_string($hash)) {
            return null;
        }
        unset($fields['hash']);
        ksort($fields);

        $checkString = collect($fields)->map(fn ($v, $k) => "{$k}={$v}")->implode("\n");
        $secret = hash_hmac('sha256', self::token(), 'WebAppData', true);

        if (! hash_equals(hash_hmac('sha256', $checkString, $secret), $hash)) {
            return null;
        }
        if (now()->timestamp - (int) ($fields['auth_date'] ?? 0) > self::INIT_DATA_TTL) {
            return null;
        }

        $user = json_decode($fields['user'] ?? 'null', true);

        return is_array($user) && isset($user['id']) ? $user : null;
    }

    /**
     * Deliver a setting guide VERBATIM: title + steps, then its programming
     * barcodes (photo / albums of ≤10), uploaded from storage.
     */
    public static function sendGuide(int|string $chatId, BotKnowledge $guide, string $locale): void
    {
        self::api('sendMessage', [
            'chat_id' => $chatId,
            'text' => '🛠 '.$guide->title($locale)."\n\n".trim($guide->content($locale)),
            'disable_web_page_preview' => true,
        ], log: false);

        $images = $guide->images->filter(fn ($i) => Storage::disk('public')->exists($i->path))->values();
        foreach ($images->chunk(10) as $chunk) {
            $chunk = $chunk->values();
            if ($chunk->count() === 1) {
                $img = $chunk[0];
                self::upload('sendPhoto', ['chat_id' => $chatId, 'caption' => $img->caption($locale)], ['photo' => $img->path]);

                continue;
            }
            $files = [];
            $media = [];
            foreach ($chunk as $i => $img) {
                $files["file{$i}"] = $img->path;
                $media[] = array_filter(['type' => 'photo', 'media' => "attach://file{$i}", 'caption' => $img->caption($locale)]);
            }
            self::upload('sendMediaGroup', ['chat_id' => $chatId, 'media' => json_encode($media, JSON_UNESCAPED_UNICODE)], $files);
        }

        $guide->increment('times_sent');
        self::logOutgoing($chatId, 'guide', '🛠 '.$guide->title($locale).' (#'.$guide->id.')'.($images->count() ? ' + '.$images->count().' 📷' : ''));
    }

    /** Multipart Bot API call; $files = [field => path on the public disk]. */
    private static function upload(string $method, array $params, array $files): ?array
    {
        if (! self::configured()) {
            return null;
        }

        try {
            $request = Http::timeout(30);
            foreach ($files as $field => $path) {
                $request = $request->attach($field, Storage::disk('public')->get($path), basename($path));
            }
            $json = $request->post('https://api.telegram.org/bot'.self::token().'/'.$method, array_filter($params, fn ($v) => $v !== null))->json();
            if (! ($json['ok'] ?? false)) {
                Log::warning("Telegram {$method} failed", ['description' => $json['description'] ?? null]);
            }

            return $json;
        } catch (Throwable $e) {
            Log::warning("Telegram {$method} error: ".$e->getMessage());

            return null;
        }
    }

    /** A conversation that ended by inactivity but looked like a real buyer. */
    public static function notifyHotConversation(TelegramConversation $conversation): void
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $client = $conversation->client;

        $admin = '<a href="'.$e(route('admin.telegram-clients.show', $client)).'">Admin</a>';

        self::notify('hot_conversation', implode("\n", array_filter([
            '🔥 <b>Qiziqqan mijoz / Заинтересованный клиент</b> (suhbat tugadi, aloqa so\'ramadi / не запросил связь)',
            $client->isSite() ? '💬 Sayt chat / Чат на сайте' : null,
            '👤 '.$e($client->displayName()).($client->username ? ' (@'.$e($client->username).')' : ''),
            $client->phone ? '📞 '.$e($client->phone) : null,
            '📝 '.$e($conversation->summary),
            // Site visitors have no Telegram account to open.
            $client->telegram_user_id ? '✉️ <a href="tg://user?id='.(int) $client->telegram_user_id.'">Telegram</a> · '.$admin : '🔗 '.$admin,
        ])));
    }

    /** Send a new lead to its recipients (HTML, everything user-provided escaped). */
    /**
     * @param  string|null  $heading  first line (HTML) instead of the default per source
     * @param  string|null  $extra  update mode: show only this text as the message
     */
    public static function notifyLead(Lead $lead, ?string $page = null, ?string $heading = null, ?string $extra = null): void
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $product = $lead->product;

        // Quote cart: one line per model with qty (links to the live product page).
        $itemLines = null;
        if ($lead->items) {
            $live = Product::with('category')->whereIn('id', array_column($lead->items, 'product_id'))->get()->keyBy('id');
            $itemLines = '📦 <b>Mahsulotlar / Товары ('.count($lead->items).'):</b>'.collect($lead->items)->map(function ($item, $i) use ($live, $e) {
                $p = $live[$item['product_id']] ?? null;
                $name = $e($item['name_ru'] ?? $item['name_uz'] ?? '#'.$item['product_id']);
                $name = $p?->category ? '<a href="'.$e(route('catalog.item', [$p->category, $p, 'locale' => 'ru'])).'">'.$name.'</a>' : $name;

                return "\n".($i + 1).'. '.$name.' — <b>'.(int) $item['qty'].' ta/шт.</b>';
            })->implode('');
        }

        $lines = array_filter([
            $heading ?? match ($lead->source) {
                'bot' => '🆕 <b>Bot: menejer so\'rovi / Запрос менеджера</b>',
                'chat' => '💬 <b>Sayt chat: narx so\'rovi / Запрос из чата на сайте</b>',
                'site' => '🌐 <b>Sayt: narx so\'rovi / Запрос цены с сайта</b>',
                default => '🆕 <b>Narx so\'rovi / Запрос цены</b>',
            },
            $itemLines ?: ($product ? '📦 <a href="'.$e($product->category ? route('catalog.item', [$product->category, $product, 'locale' => 'ru']) : '').'">'.$e($product->name_ru).'</a>' : null),
            '👤 '.$e($lead->name ?: '—').($lead->telegram_username ? ' (@'.$e($lead->telegram_username).')' : ''),
            $lead->phone ? '📞 '.$e($lead->phone) : null,
            ($extra ?? $lead->message) ? '💬 '.$e($extra ?? $lead->message) : null,
            $lead->locale ? '🌍 '.strtoupper($e($lead->locale)) : null,
            $page ? '📄 <a href="'.$e($page).'">'.$e(Str::limit($page, 80)).'</a>' : null,
            $lead->telegram_user_id ? '✉️ <a href="tg://user?id='.(int) $lead->telegram_user_id.'">'.$e('Telegram').'</a>' : null,
            '🔗 <a href="'.$e(route('admin.leads.index')).'">Admin</a>',
        ]);

        // AI-assistant requests (bot + site chat → the same "Orders" sellers) vs. the website quote cart.
        self::notify(in_array($lead->source, ['bot', 'chat'], true) ? 'bot_lead' : 'site_order', implode("\n", $lines));
    }

    /** A client finished bot registration (short card for the managers). */
    public static function notifyNewClient(TelegramClient $client): void
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        self::notify('new_client', implode("\n", array_filter([
            '👋 <b>Yangi mijoz / Новый клиент</b> (bot)',
            '👤 '.$e(trim($client->name.' '.$client->surname) ?: $client->displayName()).($client->username ? ' (@'.$e($client->username).')' : ''),
            $client->phone ? '📞 '.$e($client->phone) : null,
            $client->lang ? '🌍 '.strtoupper($e($client->lang)) : null,
            '✉️ <a href="tg://user?id='.(int) $client->telegram_user_id.'">Telegram</a> · <a href="'.$e(route('admin.telegram-clients.show', $client)).'">Admin</a>',
        ])));
    }

    /**
     * Send an admin notification (HTML) to every active recipient subscribed to
     * $event (TelegramRecipient::EVENTS); none → TELEGRAM_ADMIN_CHAT_ID, so nothing
     * is lost. One failing chat doesn't stop the others. Never logged as a client
     * message, even if a manager is also a bot client.
     */
    public static function notify(string $event, string $html): void
    {
        $chats = TelegramRecipient::for($event)->pluck('chat_id')->unique()->values();
        if ($chats->isEmpty() && config('services.telegram.admin_chat_id')) {
            $chats = collect([config('services.telegram.admin_chat_id')]);
        }

        foreach ($chats as $chat) {
            $result = self::api('sendMessage', [
                'chat_id' => $chat,
                'text' => $html,
                'parse_mode' => 'HTML',
                'disable_web_page_preview' => true,
            ], log: false);
            if (! ($result['ok'] ?? false)) {
                Log::warning("Telegram notification '{$event}' not delivered", ['chat_id' => $chat, 'description' => $result['description'] ?? 'no response']);
            }
        }
    }

    // ---------------- bot setup (admin → Settings → Telegram, `telegram:setup`) ----------------

    public static function webhookUrl(): string
    {
        return route('telegram.webhook');
    }

    /** Telegram only delivers webhooks to a public HTTPS URL (APP_URL). */
    public static function webhookUrlIsHttps(): bool
    {
        return str_starts_with(self::webhookUrl(), 'https://');
    }

    public static function setWebhook(): ?array
    {
        return self::api('setWebhook', [
            'url' => self::webhookUrl(),
            'secret_token' => self::webhookSecret(),
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => true,
        ]);
    }

    public static function deleteWebhook(): ?array
    {
        return self::api('deleteWebhook', ['drop_pending_updates' => false]);
    }

    /**
     * Full bot setup: webhook, default menu button (commands — the "Katalog" Mini App
     * button is set per chat after registration), command lists uz/ru.
     *
     * @return array<string, array|null> step name => Bot API response
     */
    public static function setup(): array
    {
        return [
            'webhook' => self::setWebhook(),
            'menu button (default)' => self::api('setChatMenuButton', [
                'menu_button' => ['type' => 'commands'],
            ]),
            'commands (uz)' => self::api('setMyCommands', ['commands' => [
                ['command' => 'start', 'description' => 'Boshlash / katalog'],
                ['command' => 'end', 'description' => 'Suhbatni yakunlash'],
                ['command' => 'lang', 'description' => 'Tilni o\'zgartirish / Язык'],
            ]]),
            'commands (ru)' => self::api('setMyCommands', ['language_code' => 'ru', 'commands' => [
                ['command' => 'start', 'description' => 'Начать / каталог'],
                ['command' => 'end', 'description' => 'Завершить разговор'],
                ['command' => 'lang', 'description' => 'Сменить язык / Til'],
            ]]),
        ];
    }
}
