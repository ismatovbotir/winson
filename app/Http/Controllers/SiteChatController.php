<?php

namespace App\Http\Controllers;

use App\Models\BotKnowledge;
use App\Models\Lead;
use App\Models\TelegramClient;
use App\Models\TelegramConversation;
use App\Support\AiAssistant;
use App\Support\BotConversations;
use App\Support\Telegram;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Site chat widget (partials/site-chat + resources/js/chat.js): the Telegram
 * bot's AI assistant on the website. Same storage as the bot, typed by channel
 * "site": telegram_clients / telegram_conversations / telegram_messages.
 *
 * Visitor = encrypted cookie with a random site_token; the client row is
 * created on the first message (never on a page view). Buying intent
 * ([[lead: …]]) → lead source "chat" for the bot_lead sellers — right away
 * when the visitor's phone is known, otherwise after the inline contact form.
 */
class SiteChatController extends Controller
{
    public const COOKIE = 'winson_chat';

    /** [[lead]] waiting for the visitor's phone: summary, model, conversation id. */
    private const PENDING = 'site_chat.pending_lead';

    public function __construct(private BotConversations $conversations) {}

    /** The open conversation (for the widget's first open). */
    public function history(Request $request): JsonResponse
    {
        abort_unless(AiAssistant::configured(), 404);

        $client = $this->client($request);
        $conversation = $client?->conversations()->whereNull('ended_at')->first();
        // Idle past the timeout: the next message starts a new conversation anyway.
        if ($conversation && $conversation->last_message_at->lt(now()->subMinutes(BotConversations::timeoutMinutes()))) {
            $conversation = null;
        }

        $locale = app()->getLocale();
        $messages = $conversation
            ? $conversation->messages()->whereIn('role', ['user', 'assistant'])->get()->map(function ($m) use ($locale) {
                if ($m->role === 'user') {
                    return ['role' => 'user', 'text' => $m->text];
                }
                // Assistant rows end with "[sent guide #ID: …]" notes (AI context) → guide cards.
                preg_match_all('/^\[sent guide #(\d+):[^\]]*\]$/m', $m->text, $g);
                $guides = BotKnowledge::with('images')->whereIn('id', $g[1])->where('is_active', true)->get();

                return [
                    'role' => 'assistant',
                    'text' => trim(preg_replace('/^\[sent guide[^\]]*\]$/m', '', $m->text)),
                    'guides' => $guides->map(fn ($guide) => $this->guide($guide, $locale))->values(),
                ];
            })->values()
            : [];

        return response()->json([
            'messages' => $messages,
            'needs_contact' => $client && ! $client->phone && $request->session()->has(self::PENDING),
        ]);
    }

    /** One question → the AI answer (synchronous; a few seconds). */
    public function send(Request $request): JsonResponse
    {
        abort_unless(AiAssistant::configured(), 404);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'page' => ['nullable', 'string', 'max:300'],
        ]);
        $text = trim($data['message']);
        if ($text === '') {
            return response()->json(['error' => 'empty'], 422);
        }

        $locale = app()->getLocale();
        $client = $this->client($request) ?? $this->newClient($locale);
        if ($client->is_blocked) {
            return response()->json(['error' => 'unavailable', 'message' => __('site.chat.unavailable')], 403);
        }
        $client->update(['last_seen_at' => now()]);

        // Same daily limit as the bot (answers per client per day).
        $todayAnswers = $client->messages()->where('role', 'assistant')->where('created_at', '>=', now()->startOfDay())->count();
        if ($todayAnswers >= config('services.ai.daily_limit', 30)) {
            return response()->json(['error' => 'limit', 'message' => __('site.chat.limit')], 429);
        }

        $conversation = $this->conversations->current($client, $locale);
        $conversation->update(['last_message_at' => now()]);
        $logged = $client->messages()->create(['role' => 'user', 'type' => 'text', 'text' => Str::limit($text, 4000)]);

        $reply = app(AiAssistant::class)->answer($client, $text, $conversation);
        // Attached after the call: answer() sends history + this question separately (as in the webhook).
        $logged->update(['telegram_conversation_id' => $conversation->id]);

        if ($reply === null) {
            $fallback = __('site.chat.ai_unavailable');
            $client->messages()->create(['role' => 'bot', 'type' => 'text', 'text' => $fallback]);

            return response()->json(['reply' => $fallback, 'guides' => [], 'needs_contact' => false, 'unavailable' => true]);
        }

        // Guides follow the language of the question; otherwise the page language.
        $contentLocale = AiAssistant::guessLocale($text) === 'ru' ? 'ru' : $locale;
        $note = $reply->guides->map(fn ($g) => "[sent guide #{$g->id}: {$g->title_ru}]")->implode("\n");
        $conversation->messages()->create(['telegram_client_id' => $client->id, 'role' => 'assistant', 'text' => trim($reply->text."\n".$note)]);

        $guides = $reply->guides->map(function (BotKnowledge $guide) use ($client, $contentLocale) {
            $guide->increment('times_sent');
            $client->messages()->create(['role' => 'bot', 'type' => 'guide', 'text' => '🛠 '.$guide->title($contentLocale).' (#'.$guide->id.')'
                .($guide->images->count() ? ' + '.$guide->images->count().' 📷' : '')]);

            return $this->guide($guide, $contentLocale);
        })->values();

        $needsContact = false;
        if ($reply->lead) {
            if ($client->phone) {
                $page = $this->localPage($data['page'] ?? null);
                $conversationId = $conversation->id;
                $lead = $reply->lead;
                dispatch(function () use ($conversationId, $lead, $page) {
                    try {
                        app(BotConversations::class)->leadFromChat(TelegramConversation::findOrFail($conversationId), $lead['summary'], $lead['model'], $page);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                })->afterResponse();
            } else {
                $request->session()->put(self::PENDING, $reply->lead + ['conversation_id' => $conversation->id]);
                $needsContact = true;
            }
        }

        $replyText = $reply->text !== '' ? $reply->text : ($guides->isNotEmpty() ? __('site.chat.guide_intro') : '');

        return response()->json(['reply' => $replyText, 'guides' => $guides, 'needs_contact' => $needsContact]);
    }

    /** Inline form after buying intent: name + phone → lead for the sellers. */
    public function contact(Request $request): JsonResponse
    {
        abort_unless(AiAssistant::configured(), 404);

        // Honeypot: real visitors never see/fill this field — pretend success.
        if (filled($request->input('website'))) {
            return response()->json(['ok' => true, 'message' => __('site.chat.contact_ok')]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-()]{7,25}$/'],
            'page' => ['nullable', 'string', 'max:300'],
        ]);

        $client = $this->client($request);
        if (! $client || $client->is_blocked) {
            return response()->json(['error' => 'no_chat', 'message' => __('site.chat.error')], 422);
        }

        $phone = trim($data['phone']);
        $client->update(['name' => Str::limit(trim($data['name']), 60, ''), 'phone' => $phone, 'last_seen_at' => now()]);
        $client->messages()->create(['role' => 'user', 'type' => 'contact', 'text' => $phone]);

        $pending = $request->session()->pull(self::PENDING);
        $conversation = $pending
            ? $client->conversations()->whereKey($pending['conversation_id'] ?? 0)->first()
            : null;
        $conversation ??= $client->conversations()->first(); // latest
        $page = $this->localPage($data['page'] ?? null);
        $clientId = $client->id;
        $conversationId = $conversation?->id;

        dispatch(function () use ($pending, $conversationId, $clientId, $page) {
            try {
                $sales = app(BotConversations::class);
                $conversation = $conversationId ? TelegramConversation::find($conversationId) : null;
                if ($conversation && $pending) {
                    $sales->leadFromChat($conversation, $pending['summary'], $pending['model'] ?? null, $page);
                } elseif ($conversation) {
                    $sales->requestContact($conversation, $page);
                } else {
                    // Form without any conversation (shouldn't happen): a bare lead, still to the sellers.
                    $client = TelegramClient::findOrFail($clientId);
                    $lead = Lead::create(['source' => 'chat', 'telegram_client_id' => $client->id, 'name' => $client->displayName(), 'phone' => $client->phone, 'locale' => $client->lang]);
                    Telegram::notifyLead($lead, $page);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        })->afterResponse();

        return response()->json(['ok' => true, 'message' => __('site.chat.contact_ok')]);
    }

    // ---------------- helpers ----------------

    /** The visitor's client row from the encrypted cookie (null = hasn't written yet). */
    private function client(Request $request): ?TelegramClient
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || ! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        return TelegramClient::where('channel', 'site')->where('site_token', $token)->first();
    }

    private function newClient(string $locale): TelegramClient
    {
        $client = TelegramClient::create([
            'channel' => 'site',
            'site_token' => bin2hex(random_bytes(32)),
            'lang' => $locale,
            'registered_at' => now(),
            'last_seen_at' => now(),
        ]);
        // 1 year, httpOnly, SameSite=Lax; encrypted by the web group's EncryptCookies.
        cookie()->queue(cookie(self::COOKIE, $client->site_token, 60 * 24 * 365, null, null, null, true, false, 'lax'));

        return $client;
    }

    /** Guide card for the widget: verbatim title + steps + barcode images with captions. */
    private function guide(BotKnowledge $guide, string $locale): array
    {
        return [
            'title' => $guide->title($locale),
            'text' => trim($guide->content($locale)),
            'images' => $guide->images->map(fn ($img) => [
                'url' => asset('storage/'.$img->path),
                'caption' => $img->caption($locale),
            ])->values(),
        ];
    }

    /** Only our own pages are passed on to the managers (it's client-supplied). */
    private function localPage(?string $page): ?string
    {
        if (! $page || ! str_starts_with($page, '/') || str_starts_with($page, '//')) {
            return null;
        }

        return url(strtok($page, '#'));
    }
}
