<?php

namespace App\Http\Controllers;

use App\Models\TelegramClient;
use App\Models\TelegramConversation;
use App\Models\TelegramMessage;
use App\Support\AiAssistant;
use App\Support\BotConversations;
use App\Support\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Bot webhook (registered by `php artisan telegram:setup`).
 *
 * Client flow:
 *   /start → saved + asked to share phone → registered
 *   question → conversation starts (or continues) → AI answer (scanners only,
 *              client's language, plain text) + persistent "End conversation" button
 *   "End conversation" / /end → summary → "Should a manager contact you?" [Yes|No]
 *              → Yes creates a lead → "Rate the help" ⭐1–5 → thanks + catalog
 *   silence > AI_CONVERSATION_TIMEOUT → closed by `telegram:close-idle` (no message)
 *
 * Telegram must send our secret header. We answer 200 at once; slow AI work
 * runs after the response.
 */
class TelegramWebhookController extends Controller
{
    /** Texts of the persistent "End conversation" button, both languages. */
    private const END_COMMANDS = ['/end', '/stop', '/yakunlash'];

    public function __construct(private BotConversations $conversations) {}

    public function __invoke(Request $request)
    {
        $secret = Telegram::webhookSecret();
        if (! $secret || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            return response('forbidden', 403);
        }

        if ($callback = $request->input('callback_query')) {
            $this->callback($callback);

            return response('ok');
        }

        $message = $request->input('message');
        $from = $message['from'] ?? null;
        $chatId = $message['chat']['id'] ?? null;
        $text = trim((string) ($message['text'] ?? ''));
        // Groups: only /id (to find a managers' group chat id for admin → Settings →
        // Telegram → recipients); everything else ignored. Checked before the is_bot
        // filter so anonymous group admins (sent as GroupAnonymousBot) get it too.
        if ($chatId && ($message['chat']['type'] ?? '') !== 'private') {
            if ($text !== '' && strtolower(strtok($text, ' @')) === '/id') {
                Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => "chat_id: {$chatId}"]);
            }

            return response('ok');
        }

        if (! $from || ! $chatId || ($from['is_bot'] ?? false)) {
            return response('ok');
        }

        $client = TelegramClient::fromTelegram($from, (int) $chatId);
        if ($client->is_blocked) {
            return response('ok');
        }

        // Full log: every incoming message with its type (admin → client card).
        [$type, $content] = TelegramMessage::describe($message);
        $logged = $client->messages()->create(['role' => 'user', 'type' => $type, 'text' => Str::limit($content, 4000)]);

        $command = $text !== '' && $text[0] === '/' ? strtolower(strtok($text, ' @')) : null;

        if ($command === '/id') {
            Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => "chat_id: {$chatId}"]);

            return response('ok');
        }

        // Language: a picker button (registration step 1, or /lang later).
        if ($picked = self::pickedLanguage($text)) {
            $client->update(['lang' => $picked]);
            if (! $client->isRegistered()) {
                $this->registration($client, $message, '', null, $chatId);
            } else {
                $t = fn (string $key, array $replace = []) => __('site.tg.'.$key, $replace, $picked);
                Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('lang_changed'), 'reply_markup' => ['remove_keyboard' => true]]);
                Telegram::setCatalogMenuButton($chatId, $picked);
                $this->sendCatalogButton($chatId, $t, $picked, $t('ask_anything'));
            }

            return response('ok');
        }
        if ($command === '/lang') {
            $this->askLanguage($chatId, step: ! $client->isRegistered());

            return response('ok');
        }

        // Registration (language → phone → name → surname) before anything else.
        if (! $client->isRegistered()) {
            $this->registration($client, $message, $text, $command, $chatId);

            return response('ok');
        }

        $locale = $this->locale($client, $text);
        $t = fn (string $key, array $replace = []) => __('site.tg.'.$key, $replace, $locale);

        if (in_array($command, ['/start', '/catalog', '/katalog'], true)) {
            Telegram::setCatalogMenuButton($chatId, $locale);
            $this->sendCatalogButton($chatId, $t, $locale, $t('welcome_back', ['name' => $client->name ?: $client->first_name ?: '']));

            return response('ok');
        }

        if ($text === '') {
            Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('text_only')]);

            return response('ok');
        }

        // END of conversation (button text in either language, or a command).
        if (in_array($command, self::END_COMMANDS, true) || in_array($text, [__('site.tg.end_button', [], 'uz'), __('site.tg.end_button', [], 'ru')], true)) {
            $this->endByClient($client, $chatId, $t, $locale);

            return response('ok');
        }

        // A question: START or continue the conversation.
        $todayAnswers = $client->messages()->where('role', 'assistant')->where('created_at', '>=', now()->startOfDay())->count();
        if ($todayAnswers >= config('services.ai.daily_limit', 30)) {
            Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('limit')]);

            return response('ok');
        }

        $conversation = $this->conversations->current($client, $locale);
        $isFirstReply = ! $conversation->messages()->exists();
        $conversation->update(['last_message_at' => now()]);
        Telegram::api('sendChatAction', ['chat_id' => $chatId, 'action' => 'typing']);

        // Content (guides, fallback link) follows the language of the question; bot UI the chosen one.
        $contentLocale = AiAssistant::guessLocale($text) === 'ru' ? 'ru' : ($client->lang ?: 'uz');
        dispatch(function () use ($client, $conversation, $text, $chatId, $locale, $contentLocale, $isFirstReply, $logged) {
            $reply = app(AiAssistant::class)->answer($client, $text, $conversation);
            // Attached after the call: answer() sends history + this question separately.
            $logged->update(['telegram_conversation_id' => $conversation->id]);

            $replyText = $reply?->text;
            if ($reply === null) {
                $replyText = __('site.tg.ai_unavailable', ['url' => route('tg.home', ['locale' => $locale])], $contentLocale);
            } else {
                // History notes which guides were sent, so follow-ups have context.
                $note = $reply->guides->map(fn ($g) => '[sent guide: '.$g->title_ru.']')->implode("\n");
                $conversation->messages()->create(['telegram_client_id' => $client->id, 'role' => 'assistant', 'text' => trim($reply->text."\n".$note)]);
            }

            $keyboard = $isFirstReply ? ['reply_markup' => [
                // Persistent "End conversation" button for the rest of the conversation.
                'keyboard' => [[['text' => __('site.tg.end_button', [], $locale)]]],
                'resize_keyboard' => true,
                'is_persistent' => true,
            ]] : [];

            if ($replyText === '') {
                $replyText = __('site.tg.guide_intro', [], $locale);
            }
            // AI answers are already stored (role assistant); bot fallback texts are logged.
            Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $replyText, 'disable_web_page_preview' => true] + $keyboard, log: $reply === null);
            foreach ($reply?->guides ?? [] as $guide) {
                Telegram::sendGuide($chatId, $guide->load('images'), $contentLocale);
            }

            // Buying intent → lead + seller alert right away (after the client has the answer).
            if ($reply?->lead) {
                try {
                    app(BotConversations::class)->leadFromChat($conversation->fresh(), $reply->lead['summary'], $reply->lead['model']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        })->afterResponse();

        return response('ok');
    }

    // ---------------- conversation end ----------------

    private function endByClient(TelegramClient $client, $chatId, callable $t, string $locale): void
    {
        $conversation = $client->conversations()->whereNull('ended_at')->first();
        $hadQuestions = $conversation && $conversation->messages()->exists();

        // Remove the "End conversation" keyboard in any case.
        Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('ended'), 'reply_markup' => ['remove_keyboard' => true]]);

        if (! $hadQuestions) {
            $conversation && $this->conversations->end($conversation, 'client');
            $this->sendCatalogButton($chatId, $t, $locale, $t('ask_anything'));

            return;
        }

        // Already handed to a seller during the chat: don't ask again, go to the rating.
        if ($conversation->lead_id) {
            $this->conversations->end($conversation, 'client', summarize: false);
            $id = $conversation->id;
            dispatch(fn () => app(BotConversations::class)->summarize(TelegramConversation::findOrFail($id)))->afterResponse();
            Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('contact_ok')]);
            $this->askRating($chatId, $conversation, $t);

            return;
        }

        Telegram::api('sendMessage', [
            'chat_id' => $chatId,
            'text' => $t('ask_contact'),
            'reply_markup' => ['inline_keyboard' => [[
                ['text' => $t('contact_yes'), 'callback_data' => "c:{$conversation->id}:1"],
                ['text' => $t('contact_no'), 'callback_data' => "c:{$conversation->id}:0"],
            ]]],
        ]);

        // Closed now (a new question starts a new conversation); the AI summary is
        // written after the response — usually before the client taps a button.
        $this->conversations->end($conversation, 'client', summarize: false);
        $id = $conversation->id;
        dispatch(fn () => app(BotConversations::class)->summarize(TelegramConversation::findOrFail($id)))->afterResponse();
    }

    /** Inline buttons: c:{conversation}:{1|0} (manager contact), r:{conversation}:{1-5} (rating). */
    private function callback(array $callback): void
    {
        $data = (string) ($callback['data'] ?? '');
        $fromId = (int) ($callback['from']['id'] ?? 0);
        $message = $callback['message'] ?? [];
        $chatId = $message['chat']['id'] ?? null;

        Telegram::api('answerCallbackQuery', ['callback_query_id' => $callback['id'] ?? '']);

        if (! preg_match('/^([cr]):(\d+):(\d)$/', $data, $m) || ! $chatId) {
            return;
        }
        $conversation = TelegramConversation::with('client')->find((int) $m[2]);
        // Only the conversation's own client may answer its buttons.
        if (! $conversation || (int) $conversation->client->telegram_user_id !== $fromId) {
            return;
        }

        $locale = $conversation->locale ?: 'uz';
        $t = fn (string $key, array $replace = []) => __('site.tg.'.$key, $replace, $locale);

        $conversation->client->messages()->create(['role' => 'user', 'type' => 'button', 'text' => $m[1] === 'c'
            ? ($m[3] === '1' ? '✅ '.__('site.tg.contact_yes', [], $locale) : __('site.tg.contact_no', [], $locale))
            : '⭐ '.$m[3]]);

        // Buttons are single-use: remove them from the message that was tapped.
        Telegram::api('editMessageReplyMarkup', ['chat_id' => $chatId, 'message_id' => $message['message_id'] ?? 0, 'reply_markup' => ['inline_keyboard' => []]]);

        if ($m[1] === 'c') {
            if ($m[3] === '1') {
                $this->conversations->requestContact($conversation);
                Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('contact_ok')]);
            } else {
                $conversation->update(['wants_contact' => false]);
            }

            $this->askRating($chatId, $conversation, $t);

            return;
        }

        $rating = max(1, min(5, (int) $m[3]));
        if ($conversation->rating === null) {
            $conversation->update(['rating' => $rating]);
        }
        $this->sendCatalogButton($chatId, $t, $locale, $t($rating >= 4 ? 'thanks_good' : 'thanks_bad'));
    }

    /** ⭐1–5 buttons (once per conversation). */
    private function askRating($chatId, TelegramConversation $conversation, callable $t): void
    {
        if ($conversation->rating !== null) {
            return;
        }
        Telegram::api('sendMessage', [
            'chat_id' => $chatId,
            'text' => $t('ask_rating'),
            'reply_markup' => ['inline_keyboard' => [array_map(
                fn ($n) => ['text' => "⭐ {$n}", 'callback_data' => "r:{$conversation->id}:{$n}"],
                [1, 2, 3, 4, 5]
            )]],
        ]);
    }

    // ---------------- registration & helpers ----------------

    /** Language picker buttons (step 1 and /lang). Not translated on purpose. */
    private const LANG_BUTTONS = ['uz' => "🇺🇿 O'zbekcha", 'ru' => '🇷🇺 Русский'];

    private static function pickedLanguage(string $text): ?string
    {
        $code = array_search($text, self::LANG_BUTTONS, true);

        return $code === false ? null : $code;
    }

    private function askLanguage($chatId, bool $step = true): void
    {
        Telegram::api('sendMessage', [
            'chat_id' => $chatId,
            'text' => $step ? "1/4 · 🌐 Tilni tanlang\n1/4 · 🌐 Выберите язык" : "🌐 Tilni tanlang\n🌐 Выберите язык",
            'reply_markup' => [
                'keyboard' => [[['text' => self::LANG_BUTTONS['uz']], ['text' => self::LANG_BUTTONS['ru']]]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true,
            ],
        ]);
    }

    /**
     * Step-by-step registration, resumed wherever the client is:
     * 1 language → 2 phone (own contact) → 3 name → 4 surname → registered.
     * Commands (/start) and non-text messages just repeat the current step.
     */
    private function registration(TelegramClient $client, array $message, string $text, ?string $command, $chatId): void
    {
        if (! $client->lang) {
            $this->askLanguage($chatId);

            return;
        }

        $locale = $client->lang;
        $t = fn (string $key, array $replace = []) => __('site.tg.'.$key, $replace, $locale);

        // Step 2: phone — only the client's OWN contact (the button guarantees it).
        if (! $client->phone) {
            $contact = $message['contact'] ?? null;
            if ($contact && (int) ($contact['user_id'] ?? 0) === (int) $client->telegram_user_id) {
                $client->update(['phone' => '+'.ltrim((string) $contact['phone_number'], '+'), 'registration_step' => 'name']);
                $this->askName($client, $chatId, $t);

                return;
            }
            $this->askForContact($chatId, $t, $contact ? $t('own_contact') : $t('welcome'));

            return;
        }

        $step = $client->registration_step ?: 'name';
        if ($command !== null || $text === '' || isset($message['contact'])) {
            $step === 'surname' ? $this->askSurname($client, $chatId, $t) : $this->askName($client, $chatId, $t);

            return;
        }

        if (! TelegramClient::validName($text)) {
            Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('invalid_name')]);

            return;
        }
        $value = preg_replace('/\s+/u', ' ', trim($text));

        // Step 3: name.
        if ($step === 'name') {
            $client->update(['name' => $value, 'registration_step' => 'surname']);
            $this->askSurname($client, $chatId, $t);

            return;
        }

        // Step 4: surname → registered (managers get a "new client" alert the first time).
        $firstTime = $client->registered_at === null;
        $client->update(['surname' => $value, 'registration_step' => null, 'registered_at' => $client->registered_at ?? now()]);
        if ($firstTime) {
            $id = $client->id;
            dispatch(fn () => Telegram::notifyNewClient(TelegramClient::findOrFail($id)))->afterResponse();
        }
        Telegram::api('sendMessage', ['chat_id' => $chatId, 'text' => $t('registered', ['name' => $client->name]), 'reply_markup' => ['remove_keyboard' => true]]);
        Telegram::setCatalogMenuButton($chatId, $locale);
        $this->sendCatalogButton($chatId, $t, $locale, $t('ask_anything'));
    }

    /** Step 3 — the Telegram first name is offered as a one-tap answer. */
    private function askName(TelegramClient $client, $chatId, callable $t): void
    {
        $this->askWithSuggestion($chatId, $t('ask_name'), $client->first_name);
    }

    /** Step 4 — the Telegram last name is offered as a one-tap answer (if any). */
    private function askSurname(TelegramClient $client, $chatId, callable $t): void
    {
        $this->askWithSuggestion($chatId, $t('ask_surname'), $client->last_name);
    }

    private function askWithSuggestion($chatId, string $text, ?string $suggestion): void
    {
        $params = ['chat_id' => $chatId, 'text' => $text];
        $params['reply_markup'] = $suggestion && TelegramClient::validName($suggestion)
            ? ['keyboard' => [[['text' => trim($suggestion)]]], 'resize_keyboard' => true, 'one_time_keyboard' => true]
            : ['remove_keyboard' => true];
        Telegram::api('sendMessage', $params);
    }

    private function askForContact($chatId, callable $t, string $text): void
    {
        Telegram::api('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'reply_markup' => [
                'keyboard' => [[['text' => $t('share_phone'), 'request_contact' => true]]],
                'resize_keyboard' => true,
                'one_time_keyboard' => true,
            ],
        ]);
    }

    private function sendCatalogButton($chatId, callable $t, string $locale, string $text): void
    {
        Telegram::api('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'reply_markup' => ['inline_keyboard' => [[[
                'text' => $t('open_catalog'),
                'web_app' => ['url' => route('tg.home', ['locale' => $locale])],
            ]]]],
        ]);
    }

    /** Bot texts: the language chosen at registration; else guess from the text / Telegram app language. */
    private function locale(TelegramClient $client, string $text): string
    {
        if (in_array($client->lang, ['uz', 'ru'], true)) {
            return $client->lang;
        }
        if ($text !== '' && $text[0] !== '/') {
            return AiAssistant::guessLocale($text);
        }

        return str_starts_with((string) $client->language_code, 'ru') ? 'ru' : 'uz';
    }
}
